<?php

namespace NextDeveloper\Commons\Services;

use Illuminate\Support\Facades\Log;
use NextDeveloper\Commons\Exceptions\CannotCreateModelException;
use NextDeveloper\Commons\Helpers\DatabaseHelper;
use NextDeveloper\Commons\Services\AbstractServices\AbstractDomainsService;
use NextDeveloper\IAM\Database\Models\Accounts;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * This class is responsible from managing the data for Domains
 *
 * Class DomainsService.
 *
 * @package NextDeveloper\Commons\Database\Models
 */
class DomainsService extends AbstractDomainsService
{

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * Creates a domain. A name that already exists is refused (common_domains.name is unique); every other
     * database error is logged and reported instead of being swallowed.
     *
     * @throws CannotCreateModelException
     */
    public static function create($data)
    {
        try {
            return parent::create($data);
        } catch (\NextDeveloper\Commons\Exceptions\AbstractCommonsException $e) {
            // Already carries its own reason (e.g. the write was not allowed)
            throw $e;
        } catch (\Exception $e) {
            if ($e->getCode() == 23505) {
                throw new CannotCreateModelException('Cannot create this domain because there is exactly the same domain existing in the database.');
            }

            Log::error(__METHOD__.' | Cannot create domain: '.$e->getMessage());

            throw new CannotCreateModelException('Cannot create this domain. Error message is: '.self::reason($e));
        }
    }

    /**
     * Creates a domain for the account, or, when the name is already known:
     *  - it belongs to the same account: returns the existing domain,
     *  - nobody owns it: the account claims it, pending DNS verification (DomainClaimService),
     *  - another account owns it: DomainOwnershipException.
     *
     * Only for an account adding its own domain (the domain create endpoint). Imports and other callers that only
     * record a name must keep using create(), which never changes the owner of an existing domain.
     *
     * @throws \NextDeveloper\Commons\Exceptions\DomainOwnershipException
     * @throws CannotCreateModelException
     */
    public static function createOrClaim(array $data)
    {
        $account = self::targetAccount($data);

        if (! $account || empty($data['name'])) {
            return self::create($data);
        }

        $existing = DomainClaimService::claimExisting($data['name'], $account);

        if ($existing) {
            return $existing;
        }

        try {
            return self::create($data);
        } catch (CannotCreateModelException $e) {
            // Created by another request between the lookup and the insert
            $existing = DomainClaimService::claimExisting($data['name'], $account);

            if ($existing) {
                return $existing;
            }

            throw $e;
        }
    }

    /**
     * A database error is reported by its SQLSTATE only, so the query and its bindings do not reach the client.
     */
    private static function reason(\Exception $e): string
    {
        if ($e instanceof \Illuminate\Database\QueryException) {
            return 'database error (SQLSTATE '.$e->getCode().').';
        }

        return $e->getMessage();
    }

    private static function targetAccount(array $data): ?Accounts
    {
        if (! empty($data['iam_account_id'])) {
            $id = is_numeric($data['iam_account_id'])
                ? (int) $data['iam_account_id']
                : DatabaseHelper::uuidToId('\NextDeveloper\IAM\Database\Models\Accounts', $data['iam_account_id']);

            return $id ? Accounts::withoutGlobalScope(AuthorizationScope::class)->find($id) : null;
        }

        return UserHelper::currentAccount();
    }
}
