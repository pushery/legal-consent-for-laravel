<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Content;

use LogicException;
use Pushery\LegalConsent\Exceptions\UnresolvedPlaceholders;
use RuntimeException;

/**
 * The placeholders a legal text may use, each with the value it takes, and the one place that
 * fills them in.
 *
 * A placeholder is a name in double braces, `{{ shop.domain }}`, with or without spaces inside the
 * braces. Filling refuses a text that uses a name it was not given, and a name whose value is
 * null or blank, and the refusal names every such placeholder at once, so one correction fixes the
 * text rather than one per attempt.
 *
 * A block, `{{# shop.pixels }} … {{/ shop.pixels }}`, keeps its content where its name has a value
 * and drops it with everything inside where the name was given without one. A placeholder in a
 * dropped block is not filled and not refused. Blocks may nest. A block whose name was not given is
 * refused like a placeholder, and so is a mark without its partner.
 *
 * A value is set on one line and escaped for the format of the text it goes into: every ASCII
 * punctuation character takes a backslash in Markdown, and HTML takes entities. So a value reads as
 * it was written and never becomes markup, whatever a shop calls itself. A plain text, a title for
 * example, takes its values on one line and unescaped, to be escaped where it is shown. A value
 * given as Markdown goes into a Markdown text as written, line breaks included; the host has
 * escaped whatever a shop typed into it.
 */
final readonly class Placeholders
{
    /** A name of letters, digits, `_`, `-` and `.`, starting with a letter, in double braces. */
    public const string PATTERN = '/\{\{\s*([A-Za-z][A-Za-z0-9_.-]*)\s*\}\}/';

    /**
     * A block whose content holds no further opening mark, so that the innermost block of a nesting
     * is read first.
     */
    private const string BLOCK = '/\{\{\s*#\s*([A-Za-z][A-Za-z0-9_.-]*)\s*\}\}((?:(?!\{\{\s*#).)*?)\{\{\s*\/\s*\1\s*\}\}/s';

    /** The opening or the closing mark of a block. */
    private const string BLOCK_MARK = '/\{\{\s*[#\/]\s*([A-Za-z][A-Za-z0-9_.-]*)\s*\}\}/';

    /**
     * @param  array<string, string|null>  $values  every name a text may use, with its value
     * @param  array<string, string|null>  $markdown  the names whose value is Markdown already, with that value
     */
    public function __construct(
        public array $values = [],
        public array $markdown = [],
    ) {}

    /**
     * These placeholders, with the given names taking a value that is Markdown already. Such a value
     * fills a Markdown text as written, line breaks included, and no other format. A name given here
     * leaves the plain values.
     *
     * @param  array<string, string|null>  $values
     */
    public function withMarkdown(array $values): self
    {
        return new self(array_diff_key($this->values, $values), [...$this->markdown, ...$values]);
    }

    /**
     * The text with every block resolved and every placeholder replaced by its value, escaped for the
     * format.
     *
     * @throws UnresolvedPlaceholders when the text uses a name that has no value here, or a block mark without its partner
     * @throws LogicException when a value given as Markdown would fill an HTML text
     */
    public function fill(string $text, ContentFormat $format): string
    {
        return $this->complete($this->resolve($text, $format));
    }

    /**
     * The text filled as plain text, a title for example: every block resolved, and every value on
     * one line and unescaped, to be escaped where the text is shown.
     *
     * @throws UnresolvedPlaceholders when the text uses a name that has no value here, or a block mark without its partner
     * @throws LogicException when a value given as Markdown would fill it
     */
    public function fillText(string $text): string
    {
        return $this->complete($this->resolve($text, null));
    }

    /**
     * The text filled as far as these values reach, for a preview that is shown and never published:
     * a placeholder without a value and a block mark without its partner stay as written, and the
     * preview names them. A null format previews a plain text, as fillText() fills one.
     *
     * @throws LogicException when a value given as Markdown would fill a text that is not Markdown
     */
    public function preview(string $text, ?ContentFormat $format = null): PlaceholderPreview
    {
        return $this->resolve($text, $format);
    }

    private function complete(PlaceholderPreview $filled): string
    {
        if (! $filled->isComplete()) {
            throw UnresolvedPlaceholders::for($filled->unknown, $filled->missing, $filled->unmatched);
        }

        return $filled->text;
    }

    private function resolve(string $text, ?ContentFormat $format): PlaceholderPreview
    {
        /** @var list<string> $unknown */
        $unknown = [];

        do {
            $text = $this->replaced(self::BLOCK, function (array $match) use (&$unknown): string {
                $name = (string) $match[1];

                if (! $this->has($name)) {
                    $unknown[] = $name;

                    return '';
                }

                return $this->isBlank($name) ? '' : (string) $match[2];
            }, $text, $count);
        } while ($count > 0);

        preg_match_all(self::BLOCK_MARK, $text, $marks);
        preg_match_all(self::PATTERN, $text, $matches);

        $missing = [];

        foreach (array_values(array_unique($matches[1])) as $name) {
            if (! $this->has($name)) {
                $unknown[] = $name;
            } elseif ($this->isBlank($name)) {
                $missing[] = $name;
            }
        }

        $filled = $this->replaced(
            self::PATTERN,
            fn (array $match): string => $this->has((string) $match[1]) && ! $this->isBlank((string) $match[1])
                ? $this->insert((string) $match[1], $format)
                : (string) $match[0],
            $text,
        );

        return new PlaceholderPreview(
            text: $filled,
            unknown: array_values(array_unique($unknown)),
            missing: $missing,
            unmatched: array_values(array_unique($marks[1])),
        );
    }

    /**
     * The subject with every match of the pattern replaced. A pattern the regex engine gives up on
     * throws rather than return an empty text that would be filled, rendered and proven as if it
     * were the text.
     *
     * @param  callable(array<int|string, string>): string  $callback
     *
     * @param-out  int  $count
     */
    private function replaced(string $pattern, callable $callback, string $subject, ?int &$count = null): string
    {
        $replaced = preg_replace_callback($pattern, $callback, $subject, -1, $count);

        if ($replaced === null) {
            throw new RuntimeException('The placeholders of the legal text could not be read: '.preg_last_error_msg().'.');
        }

        return $replaced;
    }

    private function has(string $name): bool
    {
        return array_key_exists($name, $this->markdown) || array_key_exists($name, $this->values);
    }

    private function isBlank(string $name): bool
    {
        return trim((string) ($this->markdown[$name] ?? $this->values[$name] ?? '')) === '';
    }

    private function insert(string $name, ?ContentFormat $format): string
    {
        if (array_key_exists($name, $this->markdown)) {
            if ($format !== ContentFormat::Markdown) {
                throw new LogicException("The placeholder {$name} holds Markdown, and only a Markdown text can take it.");
            }

            return (string) $this->markdown[$name];
        }

        // One line: a line break inside a value could end the paragraph, the list item or the
        // table cell it stands in.
        $line = (string) preg_replace('/\s+/u', ' ', trim((string) ($this->values[$name] ?? '')));

        return match ($format) {
            ContentFormat::Html => htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'),
            ContentFormat::Markdown => (string) preg_replace('/[!-\/:-@\[-`{-~]/', '\\\\$0', $line),
            null => $line,
        };
    }
}
