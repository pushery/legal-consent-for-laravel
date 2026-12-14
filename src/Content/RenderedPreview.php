<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Content;

/**
 * A text rendered and sanitized for a preview, with what its placeholders could not fill named. It
 * carries no hash: a preview is shown, never published or proven.
 */
final readonly class RenderedPreview
{
    /**
     * @param  list<string>  $unknown  the names the text uses that were not given
     * @param  list<string>  $missing  the names that were given without a value
     * @param  list<string>  $unmatched  the names of block marks without their partner
     */
    public function __construct(
        public string $html,
        public array $unknown = [],
        public array $missing = [],
        public array $unmatched = [],
    ) {}
}
