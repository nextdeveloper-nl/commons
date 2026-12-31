<?php

namespace NextDeveloper\Commons\Console\Commands;

use Illuminate\Console\Command;
use NextDeveloper\Commons\Services\DomainClaimService;

/**
 * Releases domains that an account claimed but did not verify with a DNS TXT record in time
 * (commons.configuration.domains.validation_days). Scheduled daily by the CommonsServiceProvider.
 */
class ReleaseExpiredDomainClaimsCommand extends Command
{
    protected $signature = 'commons:release-expired-domain-claims';

    protected $description = 'Releases claimed domains whose DNS verification time ran out.';

    public function handle(): int
    {
        $this->line('Released '.DomainClaimService::releaseExpired().' unverified domain claim(s).');

        return self::SUCCESS;
    }
}
