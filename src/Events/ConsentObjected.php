<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Queue\SerializesModels;
use Pushery\LegalConsent\Models\LegalConsent;

/**
 * A subject objected (Widerspruch) — recorded as a new append-only entry. Either a
 * rebuttal of a deemed-consent fiction (§ 308 Nr. 5 lit. a BGB), or an Art. 21 objection
 * to legitimate-interest processing. In the Art. 21 case the consuming app must stop that
 * processing for the subject where no overriding grounds apply — the package emits the
 * signal; it cannot know the processing.
 *
 * Dispatched once the transaction that wrote the row commits, so a listener never acts on a row
 * that was rolled back. A row written inside a transaction of the application's own is announced
 * when that transaction commits.
 */
final readonly class ConsentObjected implements ShouldDispatchAfterCommit
{
    use SerializesModels;

    public function __construct(public LegalConsent $consent) {}
}
