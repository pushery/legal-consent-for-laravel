<?php

declare(strict_types=1);

namespace Pushery\LegalConsent\Content;

use InvalidArgumentException;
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
 * text rather than one per attempt. Double braces around anything that is no name, `{{ shop name }}`
 * for example, are refused like a name that was not given, and named by what they hold.
 *
 * A block, `{{# shop.pixels }} … {{/ shop.pixels }}`, keeps its content where its name has a value
 * and drops it with everything inside where the name was given without one. A placeholder in a
 * dropped block is not filled and not refused. Blocks may nest. A block whose name was not given is
 * refused like a placeholder, and so is a mark without its partner. Where `withBlocks()` names the
 * placeholders a block may open on, a block on any other name is no block, and its marks are refused
 * as double braces around something that is no name.
 *
 * A value is set on one line and escaped for the format of the text it goes into: every ASCII
 * punctuation character takes a backslash in Markdown, and HTML takes entities. So a value reads as
 * it was written and never becomes markup, whatever a shop calls itself. In an autolink,
 * `<{{ shop.url }}>`, Markdown keeps a backslash as written, so there a value goes in as it is where
 * it completes the autolink and holds no space, no brace, no backslash, no backtick and no `|`.
 * A plain text, a title for example, takes its values on one line and unescaped, to be escaped where
 * it is shown. A value given as Markdown goes into a Markdown text as written, line breaks included;
 * the host has escaped whatever a shop typed into it.
 */
final readonly class Placeholders
{
    /** A name of letters, digits, `_`, `-` and `.`, starting with a letter, in double braces. */
    public const string PATTERN = '/\{\{\s*([A-Za-z][A-Za-z0-9_.-]*)\s*\}\}/';

    /** A name: letters, digits, `_`, `-` and `.`, starting with a letter. */
    private const string NAME = '[A-Za-z][A-Za-z0-9_.-]*';

    /** Double braces and what they hold, which is no further pair of braces. */
    private const string BRACES = '/\{\{((?:(?!\{\{|\}\}).)*)\}\}/s';

    /** What the braces of a placeholder hold: a name. */
    private const string HOLDS_A_NAME = '/^\s*([A-Za-z][A-Za-z0-9_.-]*)\s*$/D';

    /** What the braces of a block mark hold: `#` for the opening mark or `/` for the closing one, and a name. */
    private const string HOLDS_A_MARK = '/^\s*[#\/]\s*([A-Za-z][A-Za-z0-9_.-]*)\s*$/D';

    /** Angle brackets around text without a space, placeholders included, where the `<` is not escaped: what may read as an autolink once filled. */
    private const string ANGLE_BRACKETS = '/(?<!\\\\)<(?:\{\{\s*[A-Za-z][A-Za-z0-9_.-]*\s*\}\}|[^\s<>{]|\{(?!\{))*>/';

    /** An autolink as CommonMark reads it: a URI with its scheme, or an email address. */
    private const string AUTOLINK = '/^<(?:[A-Za-z][A-Za-z0-9.+-]{1,31}:[^<>\x00-\x20\x7F]*|[a-zA-Z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*)>$/D';

    /** What a value in an autolink may not hold: a space, a control character, a brace, a backslash, a backtick, a `|` or an angle bracket. */
    private const string NOT_IN_AN_AUTOLINK = '/[\s\x00-\x1F\x7F{}\\\\`|<>]/';

    /**
     * @param  array<string, string|null>  $values  every name a text may use, with its value
     * @param  array<string, string|null>  $markdown  the names whose value is Markdown already, with that value
     * @param  list<string>|null  $blocks  the names a block may open on, or null for every name
     *
     * @throws InvalidArgumentException when a name a block may open on is no name
     */
    public function __construct(
        public array $values = [],
        public array $markdown = [],
        public ?array $blocks = null,
    ) {
        foreach ($blocks ?? [] as $name) {
            if (preg_match('/^'.self::NAME.'$/D', $name) !== 1) {
                throw new InvalidArgumentException("A block cannot open on \"{$name}\", which is no name.");
            }
        }
    }

    /**
     * These placeholders, with the given names taking a value that is Markdown already. Such a value
     * fills a Markdown text as written, line breaks included, and no other format. A name given here
     * leaves the plain values.
     *
     * @param  array<string, string|null>  $values
     */
    public function withMarkdown(array $values): self
    {
        return new self(array_diff_key($this->values, $values), [...$this->markdown, ...$values], $this->blocks);
    }

    /**
     * These placeholders, with a block opening only on the given names. A block on any other name is
     * no block: its marks stay as written and are refused as double braces around something that is
     * no name, `{{# name }}` as `# name`.
     *
     * @param  list<string>  $names
     *
     * @throws InvalidArgumentException when one of the names is no name
     */
    public function withBlocks(array $names): self
    {
        return new self($this->values, $this->markdown, $names);
    }

    /**
     * The text with every block resolved and every placeholder replaced by its value, escaped for the
     * format.
     *
     * @throws UnresolvedPlaceholders when the text uses a name that has no value here, double braces around something that is no name, or a block mark without its partner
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
     * @throws UnresolvedPlaceholders when the text uses a name that has no value here, double braces around something that is no name, or a block mark without its partner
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

        if ($this->blocks !== []) {
            $block = $this->blockPattern();

            do {
                $text = $this->replaced($block, function (array $match) use (&$unknown): string {
                    $name = (string) $match[1];

                    if (! $this->has($name)) {
                        $unknown[] = $name;

                        return '';
                    }

                    return $this->isBlank($name) ? '' : (string) $match[2];
                }, $text, $count);
            } while ($count > 0);
        }

        if ($format === ContentFormat::Markdown) {
            $text = $this->withAutolinksFilled($text);
        }

        /** @var list<string> $missing */
        $missing = [];

        /** @var list<string> $unmatched */
        $unmatched = [];

        $filled = $this->replaced(self::BRACES, function (array $braces) use ($format, &$unknown, &$missing, &$unmatched): string {
            $written = (string) $braces[0];
            $held = (string) $braces[1];

            if (preg_match(self::HOLDS_A_NAME, $held, $name) === 1) {
                if (! $this->has($name[1])) {
                    $unknown[] = $name[1];

                    return $written;
                }

                if ($this->isBlank($name[1])) {
                    $missing[] = $name[1];

                    return $written;
                }

                return $this->insert($name[1], $format);
            }

            if (preg_match(self::HOLDS_A_MARK, $held, $mark) === 1 && $this->opensABlock($mark[1])) {
                $unmatched[] = $mark[1];

                return $written;
            }

            $unknown[] = $this->named($held, $written);

            return $written;
        }, $text);

        return new PlaceholderPreview(
            text: $filled,
            unknown: array_values(array_unique($unknown)),
            missing: array_values(array_unique($missing)),
            unmatched: array_values(array_unique($unmatched)),
        );
    }

    /**
     * A block on a name that may open one, whose content holds no further opening mark of such a
     * block, so that the innermost block of a nesting is read first.
     */
    private function blockPattern(): string
    {
        $name = self::NAME;

        if ($this->blocks !== null) {
            $name = '(?:'.implode('|', array_map(static fn (string $block): string => preg_quote($block, '/'), $this->blocks)).')';
        }

        return '/\{\{\s*#\s*('.$name.')\s*\}\}((?:(?!\{\{\s*#\s*'.$name.'\s*\}\}).)*?)\{\{\s*\/\s*\1\s*\}\}/s';
    }

    /**
     * The text with every autolink its placeholders complete filled in, `<{{ shop.url }}>` for
     * example, the values as they are, since Markdown keeps a backslash in an autolink as written.
     * Angle brackets stay as written where the `<` is escaped, where a value in them is not given,
     * blank or Markdown, where it holds a space, a brace, a backslash, a backtick or a `|`, and where
     * the filled text is no autolink.
     */
    private function withAutolinksFilled(string $text): string
    {
        return $this->replaced(self::ANGLE_BRACKETS, function (array $brackets): string {
            $written = (string) $brackets[0];
            $values = [];

            preg_match_all(self::PATTERN, $written, $placeholders, PREG_SET_ORDER);

            foreach ($placeholders as $placeholder) {
                $value = $this->asAnAutolinkTakesIt($placeholder[1]);

                if ($value === null) {
                    return $written;
                }

                $values[$placeholder[0]] = $value;
            }

            $link = strtr($written, $values);

            return preg_match(self::AUTOLINK, $link) === 1 ? $link : $written;
        }, $text);
    }

    /**
     * The value of a placeholder as an autolink takes it: given as plain text, not blank, on one line,
     * and holding no space, no control character, no brace, no backslash, no backtick, no `|` and no
     * angle bracket. Inside an autolink Markdown reads no emphasis, link or entity, so those
     * characters stay. A backtick could close a code span that opened before the autolink, and a `|`
     * splits the cell of a table before the autolink is read. Null for any other value.
     */
    private function asAnAutolinkTakesIt(string $name): ?string
    {
        if (! array_key_exists($name, $this->values) || array_key_exists($name, $this->markdown) || $this->isBlank($name)) {
            return null;
        }

        $line = $this->line($name);

        return preg_match(self::NOT_IN_AN_AUTOLINK, $line) === 0 ? $line : null;
    }

    /** What double braces hold, on one line, or the braces as written where they hold nothing. */
    private function named(string $held, string $written): string
    {
        $named = trim((string) preg_replace('/\s+/', ' ', $held));

        return $named === '' ? $written : $named;
    }

    private function opensABlock(string $name): bool
    {
        return $this->blocks === null || in_array($name, $this->blocks, true);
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

    /**
     * The plain value of a placeholder on one line: a line break inside a value could end the
     * paragraph, the list item or the table cell it is set in.
     */
    private function line(string $name): string
    {
        return (string) preg_replace('/\s+/u', ' ', trim((string) ($this->values[$name] ?? '')));
    }

    private function insert(string $name, ?ContentFormat $format): string
    {
        if (array_key_exists($name, $this->markdown)) {
            if ($format !== ContentFormat::Markdown) {
                throw new LogicException("The placeholder {$name} holds Markdown, and only a Markdown text can take it.");
            }

            return (string) $this->markdown[$name];
        }

        $line = $this->line($name);

        return match ($format) {
            ContentFormat::Html => htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'),
            ContentFormat::Markdown => (string) preg_replace('/[!-\/:-@\[-`{-~]/', '\\\\$0', $line),
            null => $line,
        };
    }
}
