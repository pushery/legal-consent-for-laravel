<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Queue\SerializesModels;
use Pushery\LegalConsent\Models\LegalConsent;

/**
 * A subject exercised a free right to terminate before a change took effect (§ 675g /
 * § 327r Abs. 3 BGB / P2B) — recorded as a new append-only entry. The consuming app owns
 * the actual contract end (cancel the subscription, close the account); the package emits
 * the signal and records the provable ledger entry.
 *
 * Dispatched once the transaction that wrote the row commits, so a listener never acts on a row
 * that was rolled back. A row written inside a transaction of the application's own is announced
 * when that transaction commits.
 */
final readonly class ConsentTerminated implements ShouldDispatchAfterCommit
{
    use SerializesModels;

    public function __construct(public LegalConsent $consent) {}
}
