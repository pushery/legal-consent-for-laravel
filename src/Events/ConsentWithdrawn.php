<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Queue\SerializesModels;
use Pushery\LegalConsent\Models\LegalConsent;

/**
 * A real consent was withdrawn (Art. 7(3)) — recorded as a new append-only entry.
 * Consumers should stop the withdrawn processing where no other legal basis applies
 * (Art. 17(1)(b)).
 *
 * Dispatched once the transaction that wrote the row commits, so a listener never acts on a row
 * that was rolled back. A row written inside a transaction of the application's own is announced
 * when that transaction commits.
 */
final readonly class ConsentWithdrawn implements ShouldDispatchAfterCommit
{
    use SerializesModels;

    public function __construct(public LegalConsent $consent) {}
}
