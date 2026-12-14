<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Queue\SerializesModels;
use Pushery\LegalConsent\Models\LegalConsent;

/**
 * A consent / acknowledgment / re-acceptance was appended to the ledger. Consumers
 * may react (analytics, mail, downstream sync); the package itself does not listen to it.
 *
 * Dispatched once the transaction that wrote the row commits, so a listener never acts on a row
 * that was rolled back. A row written inside a transaction of the application's own is announced
 * when that transaction commits.
 */
final readonly class ConsentRecorded implements ShouldDispatchAfterCommit
{
    use SerializesModels;

    public function __construct(public LegalConsent $consent) {}
}
