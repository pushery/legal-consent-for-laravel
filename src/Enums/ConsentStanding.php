<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Enums;

use Pushery\LegalConsent\Support\ConsentGate;

/**
 * Where a subject stands on one document, as a list of people shows it in a column.
 *
 * The ledger keeps every action, and {@see ConsentGate::standingFor()} folds it into what a subject
 * holds. A list needs one word per cell, and a filter needs the same word as a condition. Both come
 * from here: {@see self::of()} classifies a standing that was read, and
 * {@see ConsentGate::whereStanding()} narrows a query to the subjects one case describes. The two
 * agree because they apply the same rules to the same rows.
 *
 * `Current` and `Outdated` depend on which major is in force, and that is the caller's to say. The
 * gate compares against the active version of the reader's locale, a list may compare against the
 * highest active major across languages. Both methods take it as an argument and leave the rest to
 * the fold.
 */
enum ConsentStanding: string
{
    /** The subject has no ledger entry for the document. That is not a refusal. */
    case None = 'none';

    /** Entries exist and nothing is held: withdrawn, declined, terminated, or only an objection on record. */
    case Ended = 'ended';

    /** Nothing is held, and the newest entry is a request to opt in that has not been confirmed. */
    case Pending = 'pending';

    /** The subject holds a major below the one in force. */
    case Outdated = 'outdated';

    /** The subject holds the major in force, or a later one. */
    case Current = 'current';

    /**
     * The case one key of a standing describes.
     *
     * The order of the questions matters. `held` carries a 0 for an ended holding and for one taken at
     * a `0.x` version alike, so whether anything is held at all is read from `version`, which the fold
     * clears to null when a holding ends, and only then is the major compared.
     *
     * A pending request decides only while nothing is held. A subject who holds the document and asks
     * to opt in again still holds it.
     *
     * @param  array{held: array<string, int>, version: array<string, string|null>, at: array<string, string|null>, pending: list<string>, latest: array<string, array{action: string, at: string|null}>, ended: array<string, array{action: string, at: string|null}|null>}  $standing  from {@see ConsentGate::standingFor()} or one entry of {@see ConsentGate::standingsFor()}
     * @param  int  $majorInForce  the major a subject must hold to count as current
     */
    public static function of(array $standing, string $key, int $majorInForce): self
    {
        if (! array_key_exists($key, $standing['latest'])) {
            return self::None;
        }

        if (($standing['version'][$key] ?? null) === null) {
            return in_array($key, $standing['pending'], true) ? self::Pending : self::Ended;
        }

        return ConsentGate::holds($standing['held'], $key, $majorInForce) ? self::Current : self::Outdated;
    }
}
