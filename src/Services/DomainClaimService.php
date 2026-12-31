<?php

namespace NextDeveloper\Commons\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\Commons\Database\Models\Domains;
use NextDeveloper\Commons\Exceptions\DomainOwnershipException;
use NextDeveloper\IAM\Database\Models\Accounts;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;

/**
 * Lets an account add a domain name that is already known to the platform, and prove it owns it.
 *
 *  - A name nobody owns is linked to the account right away as a pending claim: is_validated stays false and
 *    validation_expires_at is set. The account has `validation_days` to publish a DNS TXT record; when the time
 *    runs out the claim is released (see ReleaseExpiredDomainClaimsCommand).
 *  - A name owned by another account is refused, unless that ownership was never verified: then the account
 *    that publishes the TXT record takes the domain over.
 *
 * The TXT value is derived from the domain and the account, so it needs no storage and one account can not
 * reuse the value of another.
 */
class DomainClaimService
{
    public const DEFAULT_RECORD_PREFIX = '_domain-verification';

    public const DEFAULT_VALIDATION_DAYS = 15;

    /**
     * Finds a domain by name, ignoring the account scope. Only exact names: common_domains is very large and
     * name has a unique index.
     */
    public static function findByName(string $name): ?Domains
    {
        $name = trim($name);
        $names = array_values(array_unique([$name, mb_strtolower($name)]));

        return Domains::withoutGlobalScope(AuthorizationScope::class)
            ->whereIn('name', $names)
            ->first();
    }

    /**
     * Returns the domain for the account when the name already exists (claiming it if nobody owns it), or null
     * when the name is new and has to be created.
     *
     * @throws DomainOwnershipException
     */
    public static function claimExisting(string $name, Accounts $account): ?Domains
    {
        $domain = self::findByName($name);

        if (! $domain) {
            return null;
        }

        if ($domain->iam_account_id == $account->id) {
            return $domain;
        }

        if ($domain->iam_account_id) {
            throw new DomainOwnershipException($domain->is_validated
                ? 'This domain is already used by another account.'
                : 'This domain is already used by another account. If you own it, add the DNS TXT record shown '.
                  'in the domain verification step to move it to your account.');
        }

        $domain->updateQuietly([
            'iam_account_id' => $account->id,
            'is_validated' => false,
            'validation_expires_at' => Carbon::now()->addDays(self::validationDays()),
        ]);

        self::forgetCache($domain);

        Log::info(__METHOD__.' | Domain '.$domain->uuid.' claimed by account '.$account->uuid.', pending DNS verification.');

        return $domain->fresh();
    }

    /**
     * The TXT record the account has to publish for the domain.
     */
    public static function record(Domains $domain, Accounts $account): array
    {
        return [
            'type' => 'TXT',
            'name' => self::recordPrefix().'.'.$domain->name,
            'value' => self::recordValue($domain, $account),
            'is_validated' => (bool) $domain->is_validated && $domain->iam_account_id == $account->id,
            'validation_expires_at' => $domain->iam_account_id == $account->id ? $domain->validation_expires_at : null,
        ];
    }

    /**
     * Checks the DNS TXT record and, when it matches, makes the domain a verified domain of the account (taking
     * it over from an account that never verified it).
     *
     * @throws DomainOwnershipException
     */
    public static function verify(Domains $domain, Accounts $account): Domains
    {
        if ($domain->iam_account_id && $domain->iam_account_id != $account->id && $domain->is_validated) {
            throw new DomainOwnershipException('This domain is already used by another account.');
        }

        if (! static::hasRecord($domain, $account)) {
            throw new DomainOwnershipException('We could not find the DNS TXT record yet. Add it at your DNS '.
                'provider and try again; DNS changes can take some time to appear.');
        }

        $previousAccountId = $domain->iam_account_id;

        DB::transaction(function () use ($domain, $account, $previousAccountId) {
            if ($previousAccountId && $previousAccountId != $account->id) {
                // The previous owner never proved ownership: it loses the domain, also as its primary domain.
                DB::table('iam_accounts')
                    ->where('id', $previousAccountId)
                    ->where('common_domain_id', $domain->id)
                    ->update(['common_domain_id' => null]);
            }

            $domain->updateQuietly([
                'iam_account_id' => $account->id,
                'is_validated' => true,
                'validation_expires_at' => null,
            ]);
        });

        self::forgetCache($domain);

        Log::info(__METHOD__.' | Domain '.$domain->uuid.' verified by account '.$account->uuid.
            ($previousAccountId && $previousAccountId != $account->id ? ', taken over from account id '.$previousAccountId : '').'.');

        return $domain->fresh();
    }

    /**
     * Releases claims whose verification time ran out. Returns the number of released domains.
     */
    public static function releaseExpired(): int
    {
        $released = 0;

        Domains::withoutGlobalScope(AuthorizationScope::class)
            ->whereNotNull('validation_expires_at')
            ->where('validation_expires_at', '<', Carbon::now())
            ->where('is_validated', false)
            ->orderBy('id')
            ->chunkById(500, function ($domains) use (&$released) {
                foreach ($domains as $domain) {
                    DB::transaction(function () use ($domain) {
                        if ($domain->iam_account_id) {
                            DB::table('iam_accounts')
                                ->where('id', $domain->iam_account_id)
                                ->where('common_domain_id', $domain->id)
                                ->update(['common_domain_id' => null]);
                        }

                        $domain->updateQuietly([
                            'iam_account_id' => null,
                            'validation_expires_at' => null,
                        ]);
                    });

                    self::forgetCache($domain);

                    Log::info(__METHOD__.' | Released unverified domain claim '.$domain->uuid.'.');

                    $released++;
                }
            });

        return $released;
    }

    public static function recordValue(Domains $domain, Accounts $account): string
    {
        return 'verification='.substr(hash_hmac('sha256', $domain->uuid.'|'.$account->uuid, (string) config('app.key')), 0, 40);
    }

    protected static function hasRecord(Domains $domain, Accounts $account): bool
    {
        $expected = self::recordValue($domain, $account);

        foreach (static::lookupTxt(self::recordPrefix().'.'.$domain->name) as $value) {
            if (trim($value, " \"\t") === $expected) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string[]
     */
    protected static function lookupTxt(string $host): array
    {
        $records = @dns_get_record($host, DNS_TXT);

        if (! is_array($records)) {
            return [];
        }

        return array_map(
            fn ($record) => isset($record['entries']) ? implode('', $record['entries']) : ($record['txt'] ?? ''),
            $records
        );
    }

    protected static function recordPrefix(): string
    {
        return config('commons.configuration.domains.verification_record_prefix', self::DEFAULT_RECORD_PREFIX);
    }

    protected static function validationDays(): int
    {
        return (int) config('commons.configuration.domains.validation_days', self::DEFAULT_VALIDATION_DAYS);
    }

    protected static function forgetCache(Domains $domain): void
    {
        Cache::forget(CacheHelper::getKey('Domains', $domain->uuid, 'Transformed'));
    }
}
