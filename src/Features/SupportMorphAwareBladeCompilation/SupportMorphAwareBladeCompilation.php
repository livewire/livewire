<?php

namespace Livewire\Features\SupportMorphAwareBladeCompilation;

use Illuminate\Support\Arr;
use Livewire\ComponentHook;
use Livewire\Livewire;

use function Livewire\on;

class SupportMorphAwareBladeCompilation extends ComponentHook
{
    protected static $shouldInjectConditionalMarkers = false;
    protected static $shouldInjectLoopMarkers = false;

    private const LIVEWIRE_CHECK_OPENING_TAG = '<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?>';
    private const LIVEWIRE_CHECK_CLOSING_TAG = '<?php endif; ?>';

    private const LOOP_DIRECTIVES = [
        'foreach' => true,
        'forelse' => true,
        'for' => true,
        'while' => true,
    ];

    private const END_LOOP_DIRECTIVES = [
        'endforeach' => true,
        'endfor' => true,
        'endwhile' => true,
    ];

    public static function provide()
    {
        on('flush-state', function () {
            static::$shouldInjectConditionalMarkers = config('livewire.inject_morph_markers', true);
            static::$shouldInjectLoopMarkers = config('livewire.smart_wire_keys', true);
        });

        static::$shouldInjectConditionalMarkers = config('livewire.inject_morph_markers', true);
        static::$shouldInjectLoopMarkers = config('livewire.smart_wire_keys', true);

        if (! static::$shouldInjectConditionalMarkers && ! static::$shouldInjectLoopMarkers) {
            return;
        }

        static::registerPrecompilers();
    }

    public static function registerPrecompilers()
    {
        $compiler = app('blade.compiler');

        $directives = [
            '@if' => '@endif',
            '@unless' => '@endunless',
            '@error' => '@enderror',
            '@isset' => '@endisset',
            '@empty' => '@endempty',
            '@auth' => '@endauth',
            '@guest' => '@endguest',
            '@switch' => '@endswitch',
            '@foreach' => '@endforeach',
            '@forelse' => '@endforelse',
            '@while' => '@endwhile',
            '@for' => '@endfor',
        ];

        $compiler->precompiler(function ($entire) use ($compiler, $directives) {
            $conditions = \Livewire\invade($compiler)->conditions;

            foreach (array_keys($conditions) as $conditionalDirective) {
                $directives['@'.$conditionalDirective] = '@end'.$conditionalDirective;
            }

            $entire = static::compileDirectives($entire, $directives);

            return $entire;
        });
    }

    /*
     * This method is a modified version of the Blade compiler's `compileStatements` method.
     * It finds all directives in the template, gets the expression if it has parentheses
     * and prefixes the opening directives and suffixes the closing directives.
     */
    public static function compileDirectives($template, $directives)
    {
        // First, let's match ALL blade directives on the page, not just conditionals...
        preg_match_all(
            '/\B@(@?\w+(?:::\w+)?)([ \t]*)(\( ( [\S\s]*? ) \))?/x',
            $template,
            $matches,
            PREG_OFFSET_CAPTURE
        );

        if (empty($matches[0])) {
            return $template;
        }

        $openingLookup = [];
        $closingLookup = [];
        $hasEmptyOpening = false;

        foreach ($directives as $opening => $closing) {
            $openName = strtolower(ltrim($opening, '@'));
            $closeName = strtolower(ltrim($closing, '@'));

            if ($openName === 'empty') {
                $hasEmptyOpening = true;
            } else {
                $openingLookup[$openName] = true;
            }

            $closingLookup[$closeName] = true;
        }

        $openingDirectivesPattern = null;
        $closingDirectivesPattern = null;
        // This is for an `@empty` inside a `@forelse` loop, not `@empty()` conditional directive...
        $loopEmptyDirectivePattern = '/@empty(?!\s*\()/mUxi';

        $openPrefix = static::$shouldInjectConditionalMarkers
            ? self::LIVEWIRE_CHECK_OPENING_TAG.'<!--[if BLOCK]><![endif]-->'.self::LIVEWIRE_CHECK_CLOSING_TAG
            : '';

        $loopOpenPrefixInner = (static::$shouldInjectConditionalMarkers ? '<!--[if BLOCK]><![endif]-->' : '')
            .(static::$shouldInjectLoopMarkers ? '<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?>' : '');
        $loopOpenPrefix = $loopOpenPrefixInner !== ''
            ? self::LIVEWIRE_CHECK_OPENING_TAG.$loopOpenPrefixInner.self::LIVEWIRE_CHECK_CLOSING_TAG
            : '';
        $loopOpenSuffix = static::$shouldInjectLoopMarkers
            ? self::LIVEWIRE_CHECK_OPENING_TAG.'<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?>'.self::LIVEWIRE_CHECK_CLOSING_TAG
            : '';

        $closeSuffix = static::$shouldInjectConditionalMarkers
            ? self::LIVEWIRE_CHECK_OPENING_TAG.'<!--[if ENDBLOCK]><![endif]-->'.self::LIVEWIRE_CHECK_CLOSING_TAG
            : '';

        $loopClosePrefix = static::$shouldInjectLoopMarkers
            ? self::LIVEWIRE_CHECK_OPENING_TAG.'<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?>'.self::LIVEWIRE_CHECK_CLOSING_TAG
            : '';
        $loopCloseSuffixInner = (static::$shouldInjectConditionalMarkers ? '<!--[if ENDBLOCK]><![endif]-->' : '')
            .(static::$shouldInjectLoopMarkers ? '<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?>' : '');
        $loopCloseSuffix = $loopCloseSuffixInner !== ''
            ? self::LIVEWIRE_CHECK_OPENING_TAG.$loopCloseSuffixInner.self::LIVEWIRE_CHECK_CLOSING_TAG
            : '';

        $loopEmptyPrefix = $loopClosePrefix;
        $loopEmptySuffix = static::$shouldInjectLoopMarkers
            ? self::LIVEWIRE_CHECK_OPENING_TAG.'<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?>'.self::LIVEWIRE_CHECK_CLOSING_TAG
            : '';

        $earlyExitMarker = static::$shouldInjectConditionalMarkers
            ? self::LIVEWIRE_CHECK_OPENING_TAG.'<!--[if ENDBLOCK]><![endif]-->'.self::LIVEWIRE_CHECK_CLOSING_TAG
            : '';

        // Find all tags which shouldn't have directives processed inside them...
        $excludedRanges = static::findIgnoredTagRanges($template, ['script', 'style']);

        $templateLength = strlen($template);
        $cursor = $templateLength;
        $chunks = [];

        for ($i = count($matches[0]) - 1; $i >= 0; $i--) {
            $match = [
                $matches[0][$i][0],
                $matches[1][$i][0],
                $matches[2][$i][0],
                $matches[3][$i][0] ?: null,
                $matches[4][$i][0] ?: null,
            ];

            $matchPosition = $matches[0][$i][1];

            // If the blade directive is escaped with an extra `@` then we don't want to process it...
            if ($match[1][0] === '@') {
                continue;
            }

            // Skip directives inside ignored tags...
            if ($excludedRanges !== [] && static::isInExcludedRange($matchPosition, $excludedRanges)) {
                continue;
            }

            // Here we check to see if we have properly found the closing parenthesis by
            // regex pattern or not, and will recursively continue on to the next ")"
            // then check again until the tokenizer confirms we find the right one.
            while (
                isset($match[4])
                && str_ends_with($match[0], ')')
                && ! static::hasEvenNumberOfParentheses($match[0])
            ) {
                $afterPosition = $matchPosition + strlen($match[0]);

                if ($afterPosition >= $templateLength) {
                    break;
                }

                $closingPos = strpos($template, ')', $afterPosition);

                // If an unbalanced directive reaches an already-emitted chunk to its right,
                // materialize the suffix once so the remaining scan sees the exact updated template.
                if ($chunks !== [] && ($closingPos === false || $closingPos >= $cursor)) {
                    $chunks[] = substr($template, 0, $cursor);
                    $template = implode('', array_reverse($chunks));
                    $chunks = [];
                    $templateLength = strlen($template);
                    $cursor = $templateLength;
                    $closingPos = strpos($template, ')', $afterPosition);
                }

                $rest = $closingPos === false
                    ? substr($template, $afterPosition)
                    : substr($template, $afterPosition, $closingPos - $afterPosition);

                if (
                    isset($matches[0][$i - 1])
                    && str_contains($rest.')', $matches[0][$i - 1][0])
                ) {
                    unset($matches[0][$i - 1]);
                    $i--;
                }

                $match[0] = $match[0].$rest.')';
                $match[3] = $match[3].$rest.')';
                $match[4] = $match[4].$rest;
            }

            // If an expanded match overlaps already-emitted chunks, materialize once so offsets match.
            if ($chunks !== [] && $matchPosition + strlen($match[0]) > $cursor) {
                $chunks[] = substr($template, 0, $cursor);
                $template = implode('', array_reverse($chunks));
                $chunks = [];
                $templateLength = strlen($template);
                $cursor = $templateLength;
            }

            $lowerName = strtolower($match[1]);
            $canUseDirectLookup = ctype_alpha($lowerName) && ($match[3] === null || ! str_contains($match[3], '@'));

            $kind = null;

            if ($canUseDirectLookup) {
                if (isset($openingLookup[$lowerName]) || ($hasEmptyOpening && $lowerName === 'empty' && $match[3] !== null)) {
                    $kind = 'open';
                } elseif (isset($closingLookup[$lowerName])) {
                    $kind = 'close';
                } elseif ($lowerName === 'empty' && $match[3] === null) {
                    $kind = 'loopEmpty';
                } elseif ($match[1] === 'continue' || $match[1] === 'break') {
                    $kind = 'earlyExit';
                }
            } else {
                $openingDirectivesPattern ??= static::directivesPattern(array_keys($directives));

                if (preg_match($openingDirectivesPattern, $match[0])) {
                    $kind = 'open';
                } else {
                    $closingDirectivesPattern ??= static::directivesPattern(array_values($directives));

                    if (preg_match($closingDirectivesPattern, $match[0])) {
                        $kind = 'close';
                    } elseif (preg_match($loopEmptyDirectivePattern, $match[0])) {
                        $kind = 'loopEmpty';
                    } elseif (preg_match('/@(continue|break)(?![a-zA-Z])/', $match[0])) {
                        $kind = 'earlyExit';
                    }
                }
            }

            if ($kind === null) {
                continue;
            }

            $found = $match[0];
            $prefix = '';
            $suffix = '';
            $replacement = null;

            if ($kind === 'open') {
                $isLoop = $canUseDirectLookup
                    ? isset(self::LOOP_DIRECTIVES[$lowerName])
                    : (bool) static::isLoop($found);

                $prefix = $isLoop ? $loopOpenPrefix : $openPrefix;
                $suffix = $isLoop ? $loopOpenSuffix : '';

                if ($prefix === '' && $suffix === '') {
                    continue;
                }
            } elseif ($kind === 'close') {
                $found = rtrim($found);
                $isEndLoop = $canUseDirectLookup
                    ? isset(self::END_LOOP_DIRECTIVES[$lowerName])
                    : (bool) static::isEndLoop($found);

                $prefix = $isEndLoop ? $loopClosePrefix : '';
                $suffix = $isEndLoop ? $loopCloseSuffix : $closeSuffix;

                if ($prefix === '' && $suffix === '') {
                    continue;
                }
            } elseif ($kind === 'loopEmpty') {
                $found = rtrim($found);
                $prefix = $loopEmptyPrefix;
                $suffix = $loopEmptySuffix;

                if ($prefix === '' && $suffix === '') {
                    continue;
                }
            } else {
                if ($earlyExitMarker === '') {
                    continue;
                }

                $expression = $match[3];

                if ($expression && preg_match('/\(\s*(-?\d+)\s*\)$/', $expression, $exitMatches)) {
                    $replacement = $earlyExitMarker.'<?php '.$match[1].' '.max(1, $exitMatches[1]).'; ?>';
                } elseif ($expression) {
                    $replacement = '<?php if'.$expression.': ?>'.$earlyExitMarker.'<?php '.$match[1].'; ?><?php endif; ?>';
                } else {
                    $replacement = $earlyExitMarker.'<?php '.$match[1].'; ?>';
                }
            }

            $position = max(0, min($templateLength, (int) $matchPosition));

            if (static::isInsideHtmlTag($template, $position)) {
                continue;
            }

            $foundLength = strlen($found);
            $end = $position + $foundLength;

            if ($end > $cursor || substr_compare($template, $found, $position, $foundLength, true) !== 0) {
                continue;
            }

            if ($kind === 'close' && static::nextCharIsWord($template, $end, $cursor, $chunks)) {
                continue;
            }

            if ($kind === 'loopEmpty' && static::nextNonSpaceIsOpenParen($template, $end, $cursor, $chunks)) {
                continue;
            }

            if ($suffix !== '' && static::startsWithInTail($template, $end, $cursor, $chunks, $suffix)) {
                continue;
            }

            if ($end < $cursor) {
                $chunks[] = substr($template, $end, $cursor - $end);
            }

            $chunks[] = $replacement ?? ($prefix.$found.$suffix);
            $cursor = $position;
        }

        if ($chunks === []) {
            return $template;
        }

        if ($cursor > 0) {
            $chunks[] = substr($template, 0, $cursor);
        }

        return implode('', array_reverse($chunks));
    }

    protected static function prefixOpeningDirective($found, $template, $position)
    {
        $foundEscaped = preg_quote($found, '/');

        $livewireCheckOpeningTag = '<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?>';

        $livewireCheckClosingTag = '<?php endif; ?>';

        $prefix = '';

        $suffix = '';

        if (static::$shouldInjectConditionalMarkers) {
            $prefix = '<!--[if BLOCK]><![endif]-->';
        }

        if (static::$shouldInjectLoopMarkers && static::isLoop($found)) {
            $prefix .= '<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::openLoop(); ?>';

            $suffix .= '<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::startLoopIteration(); ?>';
        }

        if ($prefix === '' && $suffix === '') {
            return $template;
        }

        if ($prefix !== '') {
            $prefix = $livewireCheckOpeningTag.$prefix.$livewireCheckClosingTag;
        }

        if ($suffix !== '') {
            $suffix = $livewireCheckOpeningTag.$suffix.$livewireCheckClosingTag;
        }

        $prefixEscaped = preg_quote($prefix);

        $suffixEscaped = preg_quote($suffix);

        $pattern = "/(?<!{$prefixEscaped}){$foundEscaped}";

        // If the suffix is not empty, then add it to the pattern...
        if ($suffixEscaped !== '') {
            $pattern .= "(?!{$suffixEscaped})";
        }

        $pattern .= "/mUi";

        return static::replaceMatchIfNotInsideAHtmlTag($template, $position, $pattern, $found, $prefix, $suffix);
    }

    protected static function compileEarlyLoopExitDirective($found, $template, $position, $directive, $expression)
    {
        if (! static::$shouldInjectConditionalMarkers) {
            return $template;
        }

        $foundEscaped = preg_quote($found, '/');

        $livewireCheckOpeningTag = '<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?>';

        $livewireCheckClosingTag = '<?php endif; ?>';

        $marker = $livewireCheckOpeningTag.'<!--[if ENDBLOCK]><![endif]-->'.$livewireCheckClosingTag;

        /*
         * Mirrors Laravel's loop-exit compilation from
         * Illuminate\View\Compilers\Concerns\CompilesLoops::compileBreak()
         * and ::compileContinue(), adding Livewire's marker before the early exit.
         */
        if ($expression && preg_match('/\(\s*(-?\d+)\s*\)$/', $expression, $matches)) {
            $replacement = $marker.'<?php '.$directive.' '.max(1, $matches[1]).'; ?>';
        } elseif ($expression) {
            $replacement = '<?php if'.$expression.': ?>'.$marker.'<?php '.$directive.'; ?><?php endif; ?>';
        } else {
            $replacement = $marker.'<?php '.$directive.'; ?>';
        }

        $pattern = "/{$foundEscaped}/mUi";

        return static::replaceMatchIfNotInsideAHtmlTag($template, $position, $pattern, $replacement, '', '');
    }

    protected static function suffixClosingDirective($found, $template, $position)
    {
        // Opening directives can contain a space before the parens, but that causes issues with closing
        // directives. So we will just remove the trailing space if it exists...
        $found = rtrim($found);

        $foundEscaped = preg_quote($found, '/');

        $livewireCheckOpeningTag = '<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?>';

        $livewireCheckClosingTag = '<?php endif; ?>';

        $prefix = '';

        $suffix = '';

        if (static::$shouldInjectConditionalMarkers) {
            $suffix = '<!--[if ENDBLOCK]><![endif]-->';
        }

        if (static::$shouldInjectLoopMarkers && static::isEndLoop($found)) {
            $prefix .= '<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?>';

            $suffix .= '<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?>';
        }

        if ($prefix === '' && $suffix === '') {
            return $template;
        }

        if ($prefix !== '') {
            $prefix = $livewireCheckOpeningTag.$prefix.$livewireCheckClosingTag;
        }

        if ($suffix !== '') {
            $suffix = $livewireCheckOpeningTag.$suffix.$livewireCheckClosingTag;
        }

        $prefixEscaped = preg_quote($prefix);

        $suffixEscaped = preg_quote($suffix);

        $pattern = "/";

        // If the prefix is not empty, then add it to the pattern...
        if ($prefixEscaped !== '') {
            $pattern .= "(?<!{$prefixEscaped})";
        }

        $pattern .= "{$foundEscaped}(?!\w)(?!{$suffixEscaped})/mUi";

        return static::replaceMatchIfNotInsideAHtmlTag($template, $position, $pattern, $found, $prefix, $suffix);
    }

    /*
     * This is for an `@empty` inside a `@forelse` loop, not `@empty()` conditional directive. When inside a `@forelse` loop,
     * it is the `@empty` directive that actually closes the loop, not the `@endelseif` directive. So we need to ensure we
     * target the `@empty` directive but not confuse it with the `@empty()` conditional directive...
     */
    protected static function suffixLoopEmptyDirective($found, $template, $position)
    {
        // Opening directives can contain a space before the parens, but that causes issues with closing
        // directives. So we will just remove the trailing space if it exists...
        $found = rtrim($found);

        $foundEscaped = preg_quote($found, '/');

        $livewireCheckOpeningTag = '<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?>';

        $livewireCheckClosingTag = '<?php endif; ?>';

        $prefix = '';

        $suffix = '';

        if (static::$shouldInjectLoopMarkers) {
            $prefix = '<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::endLoop(); ?>';

            $suffix = '<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::closeLoop(); ?>';
        }

        if ($prefix === '' && $suffix === '') {
            return $template;
        }

        if ($prefix !== '') {
            $prefix = $livewireCheckOpeningTag.$prefix.$livewireCheckClosingTag;
        }

        if ($suffix !== '') {
            $suffix = $livewireCheckOpeningTag.$suffix.$livewireCheckClosingTag;
        }

        $prefixEscaped = preg_quote($prefix);

        $suffixEscaped = preg_quote($suffix);

        $pattern = "/(?<!{$prefixEscaped}){$foundEscaped}(?!\s*\()(?!{$suffixEscaped})/mUi";

        return static::replaceMatchIfNotInsideAHtmlTag($template, $position, $pattern, $found, $prefix, $suffix);
    }

    protected static function isLoop($found)
    {
        $loopDirectives = [
            'foreach',
            'forelse',
            'for',
            'while',
        ];

        $pattern = '/@(' . implode('|', $loopDirectives) . ')(?![a-zA-Z])/i';

        return preg_match($pattern, $found);
    }

    protected static function isEndLoop($found)
    {
        $loopDirectives = [
            'endforeach',
            // This `endforelse` should NOT be included here, but it is left here for documentation purposes. The close of a `@forelse` loop is handled by the `@empty` directive...
            // 'endforelse',
            'endfor',
            'endwhile',
        ];

        $pattern = '/@(' . implode('|', $loopDirectives) . ')(?![a-zA-Z])/i';

        return preg_match($pattern, $found);
    }

    protected static function directivesPattern($directives)
    {
        $directivesPattern = '('
            .collect($directives)
                // Ensure longer directives are in the pattern before shorter ones...
                ->sortBy(fn ($directive) => strlen($directive), descending: true)
                // Only match directives that are an exact match and not ones that
                // simply start with the provided directive here...
                ->map(fn ($directive) => $directive.'(?![a-zA-Z])')
                // @empty is a special case in that it can be used as a standalone directive
                // and also within a @forelese statement. We only want to target when it's standalone
                // by enforcing @empty has an opening parenthesis after it when matching...
                ->map(fn ($directive) => str($directive)->startsWith('@empty') ? $directive.'[^\S\r\n]*\(' : $directive)
                ->join('|')
        .')';

        // Blade directives: (@if|@foreach|...)
        $pattern = '/'.$directivesPattern.'/mUxi';

        return $pattern;
    }

    protected static function hasEvenNumberOfParentheses(string $expression)
    {
        if (
            str_ends_with($expression, ')')
            && strcspn($expression, "'\"/#`") === strlen($expression)
            && ! str_contains($expression, '<<<')
            && ! str_contains($expression, '?>')
        ) {
            return substr_count($expression, '(') === substr_count($expression, ')');
        }

        $tokens = token_get_all('<?php '.$expression);

        if (Arr::last($tokens) !== ')') {
            return false;
        }

        $opening = 0;
        $closing = 0;

        foreach ($tokens as $token) {
            if ($token == ')') {
                $closing++;
            } elseif ($token == '(') {
                $opening++;
            }
        }

        return $opening === $closing;
    }

    protected static function findIgnoredTagRanges(string $template, array $tags): array
    {
        if (empty($tags)) {
            return [];
        }

        $ranges = [];

        $escapedTags = array_map('preg_quote', $tags);
        $tagsPattern = implode('|', $escapedTags);

        // Match both opening and closing tags. This handles attributes like `<script type="text/javascript">`...
        preg_match_all(
            '/<('.$tagsPattern.')(?:\s[^>]*)?>|<\/('.$tagsPattern.')>/i',
            $template,
            $tagMatches,
            PREG_OFFSET_CAPTURE
        );

        $stack = [];

        foreach ($tagMatches[0] as $tagMatch) {
            $tag = $tagMatch[0];
            $position = $tagMatch[1];

            // Check if it's an opening tag...
            if (preg_match('/<('.$tagsPattern.')/i', $tag, $typeMatch)) {
                $type = strtolower($typeMatch[1]);
                $stack[] = ['type' => $type, 'start' => $position];
            }
            // Check if it's a closing tag...
            elseif (preg_match('/<\/('.$tagsPattern.')>/i', $tag, $typeMatch)) {
                $type = strtolower($typeMatch[1]);

                // Find the matching opening tag...
                for ($i = count($stack) - 1; $i >= 0; $i--) {
                    if ($stack[$i]['type'] === $type) {
                        $start = $stack[$i]['start'];
                        $end = $position + strlen($tag);
                        $ranges[] = [$start, $end];
                        array_splice($stack, $i, 1);
                        break;
                    }
                }
            }
        }

        return $ranges;
    }

    protected static function isInExcludedRange(int $position, array $ranges): bool
    {
        foreach ($ranges as [$start, $end]) {
            if ($position >= $start && $position < $end) {
                return true;
            }
        }

        return false;
    }

    protected static function replaceMatchIfNotInsideAHtmlTag(string $template, int $position, string $pattern, string $found, string $prefix, string $suffix): string
    {
        // Clamp the match position to the template bounds...
        $templateLength = strlen($template);
        $position = max(0, min($templateLength, (int) $position));

        // Check if we're inside an HTML tag by looking backwards...
        if (static::isInsideHtmlTag($template, $position)) {
            return $template;
        }

        $before = substr($template, 0, $position);
        $after = substr($template, $position);

        if (! preg_match($pattern, $after, $afterMatch, PREG_OFFSET_CAPTURE) || $afterMatch[0][1] !== 0) {
            return $template;
        }

        // Remove the match from the beginning of the after string...
        $after = substr($after, strlen($afterMatch[0][0]));

        return $before.$prefix.$found.$suffix.$after;
    }

    /**
     * Check if the given position in the template is inside an unclosed HTML tag.
     *
     * This looks backwards from the position to find the most recent '<' that could
     * start an HTML tag, then checks if there's a closing '>' between that '<' and
     * the position. It correctly handles '>' characters inside quoted strings and
     * Blade expressions (parentheses/braces).
     */
    protected static function isInsideHtmlTag(string $template, int $position): bool
    {
        $templateLength = strlen($template);
        $position = max(0, min($templateLength, $position));

        // Search backwards through '<' occurrences to find an HTML tag opener...
        $searchFrom = $position;

        while ($searchFrom > 0) {
            // Find last '<' before $searchFrom without copying the prefix...
            $bracketPos = strrpos($template, '<', $searchFrom - $templateLength - 1);

            if ($bracketPos === false) {
                return false;
            }

            $nextPos = $bracketPos + 1;

            if ($nextPos >= $position) {
                $searchFrom = $bracketPos;
                continue;
            }

            $next = $template[$nextPos];

            // Skip PHP tags (<?php, <?=, <?) and HTML comments (<!--)...
            if ($next === '?' || ($next === '!' && $nextPos + 2 < $position && $template[$nextPos + 1] === '-' && $template[$nextPos + 2] === '-')) {
                $searchFrom = $bracketPos;
                continue;
            }

            // Skip if this '<' doesn't start a valid HTML tag...
            // Valid: <tagname, </tagname, <!DOCTYPE, <{{ ... }}, </{{ ... }}, <{!! ... !!}, </{!! ... !!}
            if (! static::isValidHtmlTagOpener($template, $nextPos, $position)) {
                $searchFrom = $bracketPos;
                continue;
            }

            // Found a potential HTML tag opener, check if it's closed...
            return ! static::hasClosingBracketInRange($template, $bracketPos, $position);
        }

        return false;
    }

    private static function isValidHtmlTagOpener(string $template, int $nextPos, int $limit): bool
    {
        $c = $template[$nextPos];

        if (($c >= 'a' && $c <= 'z') || ($c >= 'A' && $c <= 'Z')) {
            return true;
        }

        if ($c === '/') {
            if ($nextPos + 1 >= $limit) {
                return false;
            }

            $c2 = $template[$nextPos + 1];

            if (($c2 >= 'a' && $c2 <= 'z') || ($c2 >= 'A' && $c2 <= 'Z')) {
                return true;
            }

            if ($c2 === '{') {
                return ($nextPos + 2 < $limit && $template[$nextPos + 2] === '{')
                    || ($nextPos + 3 < $limit && $template[$nextPos + 2] === '!' && $template[$nextPos + 3] === '!');
            }

            return false;
        }

        if ($c === '!') {
            if ($nextPos + 1 >= $limit) {
                return false;
            }

            $c2 = $template[$nextPos + 1];

            return ($c2 >= 'a' && $c2 <= 'z') || ($c2 >= 'A' && $c2 <= 'Z');
        }

        if ($c === '{') {
            return ($nextPos + 1 < $limit && $template[$nextPos + 1] === '{')
                || ($nextPos + 2 < $limit && $template[$nextPos + 1] === '!' && $template[$nextPos + 2] === '!');
        }

        return false;
    }

    /**
     * Check if the segment contains a '>' that closes an HTML tag.
     *
     * This ignores '>' characters that appear inside:
     * - Single or double quoted strings (attribute values)
     * - Parentheses (Blade directive expressions like @if($x > 0))
     * - Braces (Blade echo like {{ $x > 0 }})
     */
    protected static function hasClosingBracketInSegment(string $segment): bool
    {
        return static::hasClosingBracketInRange($segment, 0, strlen($segment));
    }

    private static function hasClosingBracketInRange(string $template, int $start, int $end): bool
    {
        $inSingleQuote = false;
        $inDoubleQuote = false;
        $parenDepth = 0;
        $braceDepth = 0;

        for ($i = $start + 1; $i < $end; $i++) {
            $i += strcspn($template, "'\"(){}>", $i, $end - $i);

            if ($i >= $end) {
                return false;
            }

            $char = $template[$i];
            $prevChar = $template[$i - 1];

            // Track quote state (but not if escaped)...
            if (! $inDoubleQuote && $char === "'" && $prevChar !== '\\') {
                $inSingleQuote = ! $inSingleQuote;
            } elseif (! $inSingleQuote && $char === '"' && $prevChar !== '\\') {
                $inDoubleQuote = ! $inDoubleQuote;
            } elseif (! $inSingleQuote && ! $inDoubleQuote) {
                // Track nesting depth when not inside quotes...
                if ($char === '(') {
                    $parenDepth++;
                } elseif ($char === ')') {
                    $parenDepth = max(0, $parenDepth - 1);
                } elseif ($char === '{') {
                    $braceDepth++;
                } elseif ($char === '}') {
                    $braceDepth = max(0, $braceDepth - 1);
                } elseif ($char === '>' && $parenDepth === 0 && $braceDepth === 0) {
                    // Found a top-level '>' that closes the tag...
                    return true;
                }
            }
        }

        return false;
    }

    private static function nextCharIsWord(string $template, int $end, int $cursor, array $chunks): bool
    {
        $char = null;

        if ($end < $cursor) {
            $char = $template[$end];
        } else {
            for ($k = count($chunks) - 1; $k >= 0; $k--) {
                if ($chunks[$k] !== '') {
                    $char = $chunks[$k][0];
                    break;
                }
            }
        }

        return $char !== null && (ctype_alnum($char) || $char === '_');
    }

    private static function nextNonSpaceIsOpenParen(string $template, int $end, int $cursor, array $chunks): bool
    {
        if ($end < $cursor) {
            $ws = strspn($template, " \t\n\r\f\v", $end, $cursor - $end);
            $pos = $end + $ws;

            if ($pos < $cursor) {
                return $template[$pos] === '(';
            }
        }

        for ($k = count($chunks) - 1; $k >= 0; $k--) {
            $chunk = $chunks[$k];
            $ws = strspn($chunk, " \t\n\r\f\v");

            if ($ws < strlen($chunk)) {
                return $chunk[$ws] === '(';
            }
        }

        return false;
    }

    private static function startsWithInTail(string $template, int $end, int $cursor, array $chunks, string $needle): bool
    {
        $needleLen = strlen($needle);

        if ($end < $cursor) {
            $avail = $cursor - $end;

            if ($avail >= $needleLen) {
                return substr_compare($template, $needle, $end, $needleLen, true) === 0;
            }

            if (substr_compare($template, substr($needle, 0, $avail), $end, $avail, true) !== 0) {
                return false;
            }

            $offset = $avail;
        } else {
            $offset = 0;
        }

        for ($k = count($chunks) - 1; $k >= 0 && $offset < $needleLen; $k--) {
            $chunk = $chunks[$k];
            $chunkLen = strlen($chunk);

            if ($chunkLen === 0) {
                continue;
            }

            $cmpLen = min($chunkLen, $needleLen - $offset);

            if (substr_compare($chunk, substr($needle, $offset, $cmpLen), 0, $cmpLen, true) !== 0) {
                return false;
            }

            $offset += $cmpLen;
        }

        return $offset === $needleLen;
    }
}
