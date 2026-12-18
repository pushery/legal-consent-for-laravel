<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Content;

/**
 * A text filled as far as its values reach, for a preview that is shown and never published: a
 * placeholder without a value and a block mark without its partner stay as written, and the lists
 * name them.
 */
final readonly class PlaceholderPreview
{
    /**
     * @param  list<string>  $unknown  the names the text uses that were not given, and what double braces that hold no name hold
     * @param  list<string>  $missing  the names that were given without a value
     * @param  list<string>  $unmatched  the names of block marks without their partner
     */
    public function __construct(
        public string $text,
        public array $unknown = [],
        public array $missing = [],
        public array $unmatched = [],
    ) {}

    /** Whether the text is filled completely, as {@see Placeholders::fill()} would fill it. */
    public function isComplete(): bool
    {
        return $this->unknown === [] && $this->missing === [] && $this->unmatched === [];
    }
}
