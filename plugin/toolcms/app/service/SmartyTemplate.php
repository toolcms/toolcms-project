<?php

namespace plugin\toolcms\app\service;

/**
 * Smarty-syntax template engine (compiled, implemented inside the plugin).
 *
 * It only translates syntax: compiles template text into PHP under runtime/toolcms/template, then includes it.
 * Syntax uses Smarty brace tags; variables are provided by the toolcms controllers; no smarty/smarty dependency is introduced.
 *
 * Supported:
 *   {$article.title} / {$article->title} / {$arr[$key]} / {$arr['key']}
 *   {$smarty.now} / {$smarty.get.x} / {$smarty.post.x} / {$smarty.session.x}
 *   {$smarty.const.NAME} / {$smarty.template} / {$smarty.capture.name}
 *   {$item@index} / {$item@iteration} / {$item@first} / {$item@last} / {$item@key} / {$item@total}
 *   {if condition} {elseif} {else} {/if}
 *   {foreach $arr as $item} {foreachelse} {/foreach}
 *   {foreach $arr as $k => $v name="list"} {/foreach}
 *   {section name="i" loop=$arr} {sectionelse} {/section}
 *   {for $i=1 to 10 step 2} {/for} / {for start="1" end="10" name="i"} {/for}
 *   {switch $x} {case 'a'} ... {/case} {default} ... {/default} {/switch}
 *   {while condition} {/while}
 *   {break} / {continue}
 *   {literal} ... {/literal}
 *   {strip} ... {/strip}
 *   {capture name="x"} ... {/capture}
 *   {assign var="x" value=expression} / {assign "x" $value}
 *   {append var="list" value=$item index="k"}
 *   {include file="nav" assign="x" foo="bar"}
 *   {function name="menu" level=0} ... {/function} / {call name="menu" level=2}
 *   {cycle values="a,b" name="x"} / {counter name="x" start=1}
 *   {math equation="x + y*2" x=1 y=2 format="%d"}
 *   {html_options options=$list selected=$id name="cat"}
 *   {html_checkboxes name="tags" options=$tags selected=$sel}
 *   {html_radios name="status" options=$status selected=$cur}
 *   {ldelim} / {rdelim}
 *   {* comment *}
 *   Modifiers: escape/default/count/nl2br/truncate/upper/lower/strip_tags/date_format/
 *           number_format/replace/regex_replace/cat/indent/capitalize/count_words/
 *           count_characters/wordwrap/spacify/unescape/urlencode/json_encode and more
 *   Custom functions: {text($content,120)}, {esc(...)}, {raw(...)}, {asset('css/x.css')}
 *   Native functions: {date('Y-m-d', $article.created_at)} and whitelisted functions; {:func(...)} shorthand
 *   TOOLCMS extensions: {switch}, {php}, {:func(...)} and function tags such as {text}/{esc}/{raw}/{asset}/{date}
 *   PHP code blocks: {php} ... {/php} compile verbatim into <?php ... ?>
 *
 * Template files live under themes/{theme}/ with .php extension; they can be flat (list.php, detail.php)
 * or use an index/list.php directory layout; when flat, passing index/list also falls back to the same-named file in the root.
 * After editing a template file it recompiles automatically by mtime; no webman restart or cache clear is needed.
 *
 * Not implemented: {block}/{extends} template inheritance, {eval}, {textformat}, {html_select_date}.
 * For complex logic you can still use native <?php ?> or {php}...{/php}.
 */
class SmartyTemplate
{
    /**
     * Compiler version; increment when compilation rules change so old caches expire naturally.
     */
    private const VERSION = 12;

    /**
     * Native functions callable directly in templates (other function names are left as-is and are not compiled).
     */
    private const NATIVE_FUNCS = [
        'time', 'count', 'number_format', 'mb_substr', 'mb_strlen', 'strlen',
        'implode', 'explode', 'trim', 'nl2br', 'htmlspecialchars', 'urlencode', 'rawurlencode',
        'intval', 'floatval', 'round', 'floor', 'ceil', 'abs', 'max', 'min',
        'json_decode', 'json_encode', 'in_array', 'str_replace', 'substr',
        'strtolower', 'strtoupper', 'ucfirst', 'lcfirst', 'ucwords',
        'sprintf', 'is_array', 'is_numeric', 'is_null', 'is_string', 'is_object',
        'array_key_exists', 'array_slice', 'array_merge', 'array_values', 'array_keys',
        'array_search', 'array_filter', 'array_map', 'range',
        'str_contains', 'str_starts_with', 'str_ends_with',
        'preg_match', 'preg_replace', 'strip_tags', 'htmlspecialchars_decode',
        'html_entity_decode', 'base64_encode', 'date',
    ];

    /**
     * Custom functions implemented by this class.
     */
    private const OWN_FUNCS = ['text', 'esc', 'raw', 'asset'];

    /**
     * Fully qualified class name, used in compiled output so template files do not need namespace context.
     */
    private const CLS = '\plugin\toolcms\app\service\SmartyTemplate';

    private string $theme;

    private string $themeDir;

    private string $cacheDir;

    /**
     * Reset on every parse to prevent variable-name collisions across nested loops/sections.
     */
    private int $blockSeq = 0;

    /**
     * Runtime state of {cycle}.
     * @var array<string,int>
     */
    private static array $cycleState = [];

    public function __construct(string $theme)
    {
        $this->theme = $theme;
        $this->themeDir = str_replace('\\', '/', base_path() . '/plugin/toolcms/themes/' . $theme);
        $this->cacheDir = str_replace('\\', '/', runtime_path() . '/toolcms/template/' . $theme);
    }

    /**
     * Render entry point.
     * @param string $theme Theme name.
     * @param string $path Template relative path (without .php), e.g. index/list.
     * @param array $data Template variables.
     * @return string
     */
    public static function render(string $theme, string $path, array $data = []): string
    {
        return (new self($theme))->output($path, $data);
    }

    /**
     * Render a template file; when the theme has layout.php it is wrapped automatically (the partial output is passed in as $content).
     */
    public function output(string $path, array $data = []): string
    {
        $rel = ltrim(str_replace('\\', '/', $path), '/');
        if (substr($rel, -4) !== '.php') {
            $rel .= '.php';
        }
        $file = $this->themeDir . '/' . $rel;
        // Flat themes: the controller still picks templates via index/list; if the theme root has list.php it is used directly.
        if (!is_file($file) && strpos($rel, '/') !== false) {
            $flat = basename($rel);
            if (is_file($this->themeDir . '/' . $flat)) {
                $rel = $flat;
                $file = $this->themeDir . '/' . $rel;
            }
        }
        if (!is_file($file)) {
            return '';
        }

        // Current-request metadata is uniformly attached to $site.meta, with $site.template flattened as well.
        $site = is_array($data['site'] ?? null) ? $data['site'] : [];
        $meta = is_array($site['meta'] ?? null) ? $site['meta'] : [];
        if (empty($meta['title'])) {
            $meta['title'] = (string) ($data['title'] ?? '');
            if ($meta['title'] === '' && isset($data['article']) && is_object($data['article'])) {
                $meta['title'] = (string) ($data['article']->title ?? '');
            }
        }
        $meta['template'] = preg_replace('/\.php$/', '', $rel);
        if (!isset($meta['theme'])) {
            $meta['theme'] = $this->theme;
        }
        $site['meta'] = $meta;
        $site['template'] = $meta['template'];
        $data['site'] = $site;

        $body = $this->renderFile($file, $data);
        $layout = $this->themeDir . '/layout.php';
        if (is_file($layout)) {
            $data['content'] = $body;
            return $this->renderFile($layout, $data);
        }
        return $body;
    }

    /**
     * Used by {include file="xxx"} to pull in a sub-template.
     * @param string $name Sub-template name (may include a directory, without .php).
     * @param array $vars All variables of the parent template.
     * @param string $from Relative directory of the parent template.
     * @return string
     */
    public function inc(string $name, array $vars = [], string $from = ''): string
    {
        $rel = $this->locate($name, $from);
        if ($rel === null) {
            return '';
        }
        return $this->renderFile($this->themeDir . '/' . $rel, $vars);
    }

    /**
     * Execute the compiled template.
     */
    private function renderFile(string $file, array $data): string
    {
        $php = $this->compile($file);

        $__tpl = $this;
        $theme = $this->theme;
        $site = isset($data['site']) && is_array($data['site']) ? $data['site'] : [];
        $__tpl_funcs = isset($data['__tpl_funcs']) && is_array($data['__tpl_funcs']) ? $data['__tpl_funcs'] : [];
        $__tpl_counters = isset($data['__tpl_counters']) && is_array($data['__tpl_counters']) ? $data['__tpl_counters'] : [];
        unset($data['__tpl'], $data['__vars'], $data['__file'], $data['__php'], $data['__tpl_funcs'], $data['__tpl_counters']);
        foreach (self::defaults() as $__k => $__v) {
            if (!array_key_exists($__k, $data)) {
                $$__k = $__v;
            }
        }
        extract($data, EXTR_SKIP);
        ob_start();
        include $php;
        return (string) ob_get_clean();
    }

    /**
     * Default template variables: templates can safely reference these names without warnings when the controller does not pass them.
     * @return array
     */
    private static function defaults(): array
    {
        $user = null;
        if (function_exists('session')) {
            try {
                $user = session('user');
            } catch (\Throwable $e) {
                $user = null;
            }
        }
        return [
            'site' => [],
            'params' => [],
            'categories' => [],
            'categoryTree' => [],
            'tags' => [],
            'comments' => [],
            'relatedArticles' => [],
            'prevArticle' => null,
            'nextArticle' => null,
            'liked_comments' => [],
            'articles' => null,
            'paginator' => null,
            'article' => null,
            'category' => null,
            'categoryCover' => null,
            'title' => '',
            'sidebarTitle' => '',
            'sidebarContent' => [],
            'user' => $user,
        ];
    }

    /**
     * Find the relative path of a sub-template: current directory first, then the theme root.
     */
    private function locate(string $name, string $from): ?string
    {
        $name = ltrim(str_replace('\\', '/', $name), '/');
        if (substr($name, -4) === '.php') {
            $name = substr($name, 0, -4);
        }
        if ($name === '' || strpos($name, '..') !== false) {
            return null;
        }
        $candidates = [];
        if (strpos($name, '/') !== false) {
            $candidates[] = $name . '.php';
            // For syntax like {include file="components/comment"}, fall back to the same-named file in the root when the directory does not exist.
            $candidates[] = basename($name) . '.php';
        } else {
            if ($from !== '') {
                $candidates[] = trim($from, '/') . '/' . $name . '.php';
            }
            $candidates[] = $name . '.php';
        }
        foreach ($candidates as $rel) {
            if (is_file($this->themeDir . '/' . $rel)) {
                return $rel;
            }
        }
        return null;
    }

    /**
     * Compile a template file and return the path of the compiled PHP file.
     */
    private function compile(string $file): string
    {
        $rel = str_replace('\\', '/', substr($file, strlen($this->themeDir) + 1));
        $cache = $this->cacheDir . '/' . str_replace(['/', '.'], '_', $rel) . '.php';
        $fresh = is_file($cache)
            && filemtime($cache) >= filemtime($file)
            && filemtime($cache) >= filemtime(__FILE__);
        if ($fresh) {
            return $cache;
        }
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0777, true);
        }
        $src = (string) file_get_contents($file);
        $dir = dirname($rel);
        $this->blockSeq = 0;
        $code = $this->parse($src, $dir === '.' ? '' : $dir);
        @file_put_contents($cache, $code);
        return $cache;
    }

    /**
     * Syntax translation: scan character by character, supporting nested blocks, literal and PHP code blocks, avoiding regex
     * mis-handling of braces inside strings.
     * @param string $src Raw template text.
     * @param string $fromDir Relative directory of the current template (used to locate sub-templates).
     * @return string
     */
    private function parse(string $src, string $fromDir): string
    {
        $out = '';
        $i = 0;
        $len = strlen($src);
        $stack = [];

        while ($i < $len) {
            $open = strpos($src, '{', $i);
            $phpOpen = strpos($src, '<?', $i);

            // Native PHP is allowed in templates; skip whole PHP segments to avoid treating PHP braces as tags.
            if ($phpOpen !== false && ($open === false || $phpOpen < $open)) {
                $phpClose = strpos($src, '?>', $phpOpen);
                if ($phpClose === false) {
                    $out .= substr($src, $i);
                    break;
                }
                $out .= substr($src, $i, $phpClose + 2 - $i);
                $i = $phpClose + 2;
                continue;
            }

            if ($open === false) {
                $out .= substr($src, $i);
                break;
            }

            $out .= substr($src, $i, $open - $i);

            if ($open + 1 >= $len) {
                $out .= substr($src, $open);
                break;
            }

            // Comments {* ... *}
            if ($src[$open + 1] === '*') {
                $end = strpos($src, '*}', $open + 2);
                if ($end === false) {
                    $out .= substr($src, $open);
                    break;
                }
                $i = $end + 2;
                continue;
            }

            [$content, $end] = $this->readTag($src, $open);
            if ($content === null) {
                $out .= '{';
                $i = $open + 1;
                continue;
            }

            $raw = '{' . $content . '}';
            $trimmed = trim($content);

            // {php} ... {/php} compiles verbatim into a PHP code block.
            if (preg_match('/^php\s*$/i', $trimmed)) {
                $hasClose = preg_match('/\{\s*\/php\s*\}/i', $src, $m, PREG_OFFSET_CAPTURE, $end + 1);
                if (!$hasClose) {
                    $out .= $raw;
                    $i = $end + 1;
                    continue;
                }
                $closeStart = (int)$m[0][1];
                $closeLen = strlen($m[0][0]);
                $code = substr($src, $end + 1, $closeStart - $end - 1);
                $out .= '<?php ' . $code . ' ?>';
                $i = $closeStart + $closeLen;
                continue;
            }

            // {literal} outputs verbatim up to {/literal}
            if (preg_match('/^literal\b/i', $trimmed)) {
                $close = stripos($src, '{/literal}', $end + 1);
                if ($close === false) {
                    $out .= $raw;
                    $i = $end + 1;
                    continue;
                }
                $out .= substr($src, $end + 1, $close - $end - 1);
                $i = $close + 10;
                continue;
            }

            $out .= $this->compileTag($content, $raw, $fromDir, $stack);
            $i = $end + 1;
        }

        return $out;
    }

    /**
     * Read one tag starting from {; a } inside a string does not end the tag.
     * @return array{0:?string,1:int}
     */
    private function readTag(string $src, int $open): array
    {
        $len = strlen($src);
        $quote = null;
        $depth = 0;
        for ($i = $open + 1; $i < $len; $i++) {
            $c = $src[$i];
            if ($quote !== null) {
                if ($c === '\\') {
                    $i++;
                    continue;
                }
                if ($c === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $quote = $c;
                continue;
            }
            if ($c === '{') {
                $depth++;
                continue;
            }
            if ($c === '}') {
                if ($depth === 0) {
                    return [substr($src, $open + 1, $i - $open - 1), $i];
                }
                $depth--;
            }
        }
        return [null, $open];
    }

    /**
     * Compile a single tag.
     */
    private function compileTag(string $content, string $raw, string $fromDir, array &$stack): string
    {
        $tag = trim($content);
        if ($tag === '') {
            return $raw;
        }
        if ($tag[0] === '/') {
            return $this->closeTag(substr($tag, 1), $raw, $stack);
        }

        if ($tag[0] === '$' || $tag[0] === '(' || $tag[0] === '!') {
            return $this->compileOutput($tag, $stack);
        }

        // {:func(...)} output-function shorthand.
        if ($tag[0] === ':') {
            return $this->compileOutput(ltrim(substr($tag, 1)), $stack);
        }

        $name = '';
        if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)/', $tag, $m)) {
            $name = strtolower($m[1]);
        }
        $rest = ltrim(substr($tag, strlen($m[1] ?? '')));

        switch ($name) {
            case 'if':
                if ($rest === '') {
                    return $raw;
                }
                $stack[] = ['type' => 'if'];
                return '<?php if (' . $this->expr($rest, $stack) . '): ?>';

            case 'elseif':
                if (!$this->topIs($stack, 'if') || $rest === '') {
                    return $raw;
                }
                return '<?php elseif (' . $this->expr($rest, $stack) . '): ?>';

            case 'else':
                if ($this->topIs($stack, 'if')) {
                    return '<?php else: ?>';
                }
                return $raw;

            case 'foreach':
                return $this->compileForeachOpen($rest, $fromDir, $stack);

            case 'foreachelse':
                return $this->compileForeachelse($stack, $raw);

            case 'section':
                return $this->compileSectionOpen($rest, $fromDir, $stack);

            case 'sectionelse':
                return $this->compileSectionElse($stack, $raw);

            case 'while':
                if ($rest === '') {
                    return $raw;
                }
                $stack[] = ['type' => 'while'];
                return '<?php while (' . $this->expr($rest, $stack) . '): ?>';

            case 'for':
                return $this->compileForOpen($rest, $raw, $stack);

            case 'switch':
                if ($rest === '') {
                    return $raw;
                }
                $stack[] = ['type' => 'switch', 'hasCase' => false];
                return '<?php switch (' . $this->expr($rest, $stack) . '): ?>';

            case 'case':
                return $this->compileCase($rest, $raw, $stack, false);

            case 'default':
                return $this->compileCase('', $raw, $stack, true);

            case 'append':
                return $this->compileAppend($rest, $raw, $stack);

            case 'function':
                return $this->compileFunctionDef($rest, $raw, $stack);

            case 'call':
                return $this->compileCall($rest, $raw, $stack);

            case 'counter':
                return $this->compileCounter($rest, $raw, $stack);

            case 'math':
                return $this->compileMath($rest, $raw, $stack);

            case 'html_options':
                return $this->compileHtmlOptions($rest, $raw, $stack);

            case 'html_checkboxes':
            case 'html_radios':
                return $this->compileHtmlInputs($name, $rest, $raw, $stack);

            case 'capture':
                return $this->compileCaptureOpen($rest, $stack);

            case 'strip':
                $stack[] = ['type' => 'strip'];
                return '<?php ob_start(); ?>';

            case 'nocache':
                // Compiled templates have no cached blocks; this placeholder keeps old templates compatible.
                $stack[] = ['type' => 'nocache'];
                return '';

            case 'assign':
                return $this->compileAssign($rest, $raw, $stack);

            case 'include':
                return $this->compileInclude($rest, $fromDir, $raw, $stack);

            case 'cycle':
                return $this->compileCycle($rest, $raw, $stack);

            case 'ldelim':
                return '{';

            case 'rdelim':
                return '}';

            case 'break':
                return '<?php break; ?>';

            case 'continue':
                return '<?php continue; ?>';

            case 'literal':
                // parse() already handles literal blocks; this is only a fallback here.
                return $raw;
        }

        // {func(...)} function tag.
        if ($name !== '') {
            [$funcBase, $funcFilters] = $this->splitModifiers($tag);
            if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*\((.*)\)$/s', trim($funcBase), $fm)) {
                $code = $this->compileFunction((string) $fm[1], (string) $fm[2], $stack);
                if ($code !== null) {
                    foreach ($funcFilters as $filter) {
                        $code = $this->compileFilter($code, $filter, $stack);
                    }
                    return '<?= ' . $code . ' ?>';
                }
            }
        }

        return $raw;
    }

    /**
     * Closing tag.
     */
    private function closeTag(string $name, string $raw, array &$stack): string
    {
        $name = strtolower(trim($name));
        switch ($name) {
            case 'if':
                if (!$this->topIs($stack, 'if')) {
                    return $raw;
                }
                array_pop($stack);
                return '<?php endif; ?>';

            case 'foreach':
                $ctx = $this->top($stack);
                if ($ctx === null || $ctx['type'] !== 'foreach') {
                    return $raw;
                }
                array_pop($stack);
                return !empty($ctx['has_else']) ? '<?php endif; ?>' : '<?php endforeach; ?>';

            case 'section':
                $ctx = $this->top($stack);
                if ($ctx === null || $ctx['type'] !== 'section') {
                    return $raw;
                }
                array_pop($stack);
                return !empty($ctx['has_else']) ? '<?php endif; ?>' : '<?php endfor; ?>';

            case 'while':
                if (!$this->topIs($stack, 'while')) {
                    return $raw;
                }
                array_pop($stack);
                return '<?php endwhile; ?>';

            case 'for':
                if (!$this->topIs($stack, 'for')) {
                    return $raw;
                }
                array_pop($stack);
                return '<?php endfor; ?>';

            case 'case':
            case 'default':
                if (!$this->topIs($stack, 'case')) {
                    return $raw;
                }
                array_pop($stack);
                return '<?php break; ?>';

            case 'switch':
                $code = '';
                if ($this->topIs($stack, 'case')) {
                    array_pop($stack);
                    $code = '<?php break; ?>';
                }
                if (!$this->topIs($stack, 'switch')) {
                    return $raw;
                }
                array_pop($stack);
                return $code . '<?php endswitch; ?>';

            case 'function':
                if (!$this->topIs($stack, 'function')) {
                    return $raw;
                }
                array_pop($stack);
                return '<?php return ob_get_clean(); }; ?>';

            case 'capture':
                $ctx = $this->top($stack);
                if ($ctx === null || $ctx['type'] !== 'capture') {
                    return $raw;
                }
                array_pop($stack);
                $var = $ctx['name'] ?? '__tpl_capture';
                return '<?php $' . $var . ' = ob_get_clean(); ?>';

            case 'strip':
                if (!$this->topIs($stack, 'strip')) {
                    return $raw;
                }
                array_pop($stack);
                return '<?php echo preg_replace(\'/>\\s+</\', \'><\', ob_get_clean()); ?>';

            case 'nocache':
                if (!$this->topIs($stack, 'nocache')) {
                    return $raw;
                }
                array_pop($stack);
                return '';

            default:
                return $raw;
        }
    }

    /**
     * {foreach}
     */
    private function compileForeachOpen(string $rest, string $fromDir, array &$stack): string
    {
        $attrs = $this->parseAttributes($rest);
        $name = '';
        $key = null;
        $item = null;
        $source = '';

        if (isset($attrs['from']) || isset($attrs['item'])) {
            $source = (string) ($attrs['from'] ?? '');
            $item = $this->normalizeVarName((string) ($attrs['item'] ?? 'item'));
            if (isset($attrs['key']) && trim((string) $attrs['key']) !== '') {
                $key = $this->normalizeVarName((string) $attrs['key']);
            }
            $name = trim((string) ($attrs['name'] ?? ''), '\'"');
        } else {
            // Compatible with {foreach $arr as $k => $v name="list"}
            $name = trim((string) ($attrs['name'] ?? ''), '\'"');
            $positional = (string) preg_replace('/\s+name\s*=\s*(?:"[^"]*"|\'[^\']*\'|\S+)/s', '', $rest);
            if (!preg_match('/^(.+?)\s+as\s+(.+)$/s', trim($positional), $m)) {
                return '{' . $rest . '}';
            }
            $source = $m[1];
            $target = trim($m[2]);
            if (preg_match('/^(\$[A-Za-z_][A-Za-z0-9_]*)\s*=>\s*(\$[A-Za-z_][A-Za-z0-9_]*)$/', $target, $tm)) {
                $key = ltrim($tm[1], '$');
                $item = ltrim($tm[2], '$');
            } elseif (preg_match('/^\$[A-Za-z_][A-Za-z0-9_]*$/', $target)) {
                $item = ltrim($target, '$');
            } else {
                return '{' . $rest . '}';
            }
        }

        if ($source === '' || $item === null) {
            return '{' . $rest . '}';
        }

        $id = ++$this->blockSeq;
        $loopVar = '$__tpl_loop_' . $id;
        $totalVar = '$__tpl_total_' . $id;
        $iVar = '$__tpl_i_' . $id;
        $defaultKey = $key === null ? '$__tpl_key_' . $id : '$' . $key;

        $code = '<?php ' . $loopVar . ' = ' . $this->compileValue($source, $stack) . '; '
            . $totalVar . ' = self::' . 'fcount(' . $loopVar . '); '
            . $iVar . ' = 0; '
            . 'foreach ((is_iterable(' . $loopVar . ') ? ' . $loopVar . ' : []) as '
            . $defaultKey . ' => $' . $item . '): ' . $iVar . '++; ?>';

        $stack[] = [
            'type' => 'foreach',
            'id' => $id,
            'item' => $item,
            'key' => $key,
            'keyVar' => $defaultKey,
            'name' => $name,
            'has_else' => false,
            'totalVar' => $totalVar,
            'iVar' => $iVar,
        ];

        return $code;
    }

    /**
     * {foreachelse}
     */
    private function compileForeachelse(array &$stack, string $raw): string
    {
        $ctx = $this->top($stack);
        if ($ctx === null || $ctx['type'] !== 'foreach') {
            return $raw;
        }
        if (!empty($ctx['has_else'])) {
            return $raw;
        }
        $stack[count($stack) - 1]['has_else'] = true;
        return '<?php endforeach; if (' . $ctx['iVar'] . ' === 0): ?>';
    }

    /**
     * {section}
     */
    private function compileSectionOpen(string $rest, string $fromDir, array &$stack): string
    {
        $attrs = $this->parseAttributes($rest);
        $name = trim((string) ($attrs['name'] ?? ''), '\'"');
        if ($name === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            return '{' . $rest . '}';
        }
        if (!isset($attrs['loop']) || trim((string) $attrs['loop']) === '') {
            return '{' . $rest . '}';
        }

        $id = ++$this->blockSeq;
        $loopVar = '$__tpl_section_' . $name . '_loop';
        $totalVar = '$__tpl_section_' . $name . '_total';
        $startVar = '$__tpl_section_' . $name . '_start';
        $stepVar = '$__tpl_section_' . $name . '_step';
        $maxVar = '$__tpl_section_' . $name . '_max';
        $countVar = '$__tpl_section_' . $name . '_count';
        $indexVar = '$__tpl_section_' . $name . '_index';

        $start = isset($attrs['start']) ? $this->compileValue((string) $attrs['start'], $stack) : '0';
        $step = isset($attrs['step']) ? $this->compileValue((string) $attrs['step'], $stack) : '1';
        $max = isset($attrs['max']) ? $this->compileValue((string) $attrs['max'], $stack) : '0';

        $code = '<?php ' . $loopVar . ' = ' . $this->compileValue((string) $attrs['loop'], $stack) . '; '
            . $totalVar . ' = self::fcount(' . $loopVar . '); '
            . $startVar . ' = max(0, (int)(' . $start . ')); '
            . $stepVar . ' = max(1, (int)(' . $step . ')); '
            . $maxVar . ' = max(0, (int)(' . $max . ')); '
            . $countVar . ' = 0; '
            . 'for (' . $indexVar . ' = ' . $startVar . '; ' . $indexVar . ' < ' . $totalVar . '; ' . $indexVar . ' += ' . $stepVar . '): '
            . 'if (' . $maxVar . ' > 0 && ' . $countVar . ' >= ' . $maxVar . ') break; '
            . $countVar . '++; ?>';

        $stack[] = [
            'type' => 'section',
            'id' => $id,
            'name' => $name,
            'indexVar' => $indexVar,
            'countVar' => $countVar,
            'totalVar' => $totalVar,
            'stepVar' => $stepVar,
            'maxVar' => $maxVar,
            'loopVar' => $loopVar,
            'has_else' => false,
        ];

        return $code;
    }

    /**
     * {sectionelse}
     */
    private function compileSectionElse(array &$stack, string $raw): string
    {
        $ctx = $this->top($stack);
        if ($ctx === null || $ctx['type'] !== 'section') {
            return $raw;
        }
        if (!empty($ctx['has_else'])) {
            return $raw;
        }
        $stack[count($stack) - 1]['has_else'] = true;
        return '<?php endfor; if (' . $ctx['countVar'] . ' === 0): ?>';
    }

    /**
     * {for $i=1 to 10 step 2} or {for start="1" end="10" name="i"}
     */
    private function compileForOpen(string $rest, string $raw, array &$stack): string
    {
        $var = '';
        $start = '';
        $end = '';
        $step = null;

        if (preg_match('/^(\$[A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*?)\s+to\s+(.*?)(?:\s+step\s+(.+))?$/is', trim($rest), $m)) {
            $var = ltrim($m[1], '$');
            $start = $m[2];
            $end = $m[3];
            $step = isset($m[4]) && trim($m[4]) !== '' ? $m[4] : null;
        } else {
            $attrs = $this->parseAttributes($rest);
            if (!isset($attrs['start'], $attrs['end'])) {
                return $raw;
            }
            $var = $this->normalizeVarName((string)($attrs['name'] ?? 'i'));
            $start = (string)$attrs['start'];
            $end = (string)$attrs['end'];
            if (isset($attrs['step']) && trim((string)$attrs['step']) !== '') {
                $step = (string)$attrs['step'];
            }
        }

        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $var)) {
            return $raw;
        }

        $id = ++$this->blockSeq;
        $startVar = '$__tpl_for_start_' . $id;
        $endVar = '$__tpl_for_end_' . $id;
        $stepVar = '$__tpl_for_step_' . $id;
        $iVar = '$' . $var;

        $stepCode = $step === null
            ? '((' . $startVar . ') <= (' . $endVar . ') ? 1 : -1)'
            : '(int)(' . $this->compileValue($step, $stack) . ')';
        $code = '<?php ' . $startVar . ' = (int)(' . $this->compileValue($start, $stack) . '); '
            . $endVar . ' = (int)(' . $this->compileValue($end, $stack) . '); '
            . $stepVar . ' = ' . $stepCode . '; '
            . 'if (' . $stepVar . ' === 0) { ' . $stepVar . ' = 1; } '
            . 'for (' . $iVar . ' = ' . $startVar . '; ' . $stepVar . ' > 0 ? ' . $iVar . ' <= ' . $endVar
            . ' : ' . $iVar . ' >= ' . $endVar . '; ' . $iVar . ' += ' . $stepVar . '): ?>';

        $stack[] = ['type' => 'for', 'var' => $var, 'id' => $id];
        return $code;
    }

    /**
     * {switch} / {case} / {default}
     */
    private function compileCase(string $rest, string $raw, array &$stack, bool $isDefault): string
    {
        $switchIndex = null;
        foreach (array_reverse(array_keys($stack)) as $index) {
            if (($stack[$index]['type'] ?? '') === 'switch') {
                $switchIndex = $index;
                break;
            }
        }
        if ($switchIndex === null) {
            return $raw;
        }

        $code = '';
        $topIndex = count($stack) - 1;
        if ($topIndex > $switchIndex && ($stack[$topIndex]['type'] ?? '') === 'case') {
            array_pop($stack);
            $code = '<?php break; ?>';
        }
        $stack[$switchIndex]['hasCase'] = true;
        $stack[] = ['type' => 'case', 'default' => $isDefault];

        if ($isDefault) {
            return $code . '<?php default: ?>';
        }
        return $code . '<?php case ' . $this->compileValue($rest, $stack) . ': ?>';
    }

    /**
     * {append var="list" value=$item index="k"}
     */
    private function compileAppend(string $rest, string $raw, array $stack): string
    {
        $attrs = $this->parseAttributes($rest);
        if (!isset($attrs['var'])) {
            return $raw;
        }
        $var = $this->normalizeVarName((string)$attrs['var']);
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $var)) {
            return $raw;
        }
        $value = $this->compileValue((string)($attrs['value'] ?? ''), $stack);
        $key = isset($attrs['index']) && trim((string)$attrs['index']) !== ''
            ? $this->compileAttribute((string)$attrs['index'], $stack)
            : null;
        $init = '$' . $var . ' = (isset($' . $var . ') && is_array($' . $var . ')) ? $' . $var . ' : []; ';
        $assign = $key === null
            ? '$' . $var . '[] = ' . $value . ';'
            : '$' . $var . '[' . $key . '] = ' . $value . ';';
        return '<?php ' . $init . $assign . ' ?>';
    }

    /**
     * {function name="menu" level=0} ... {/function}
     */
    private function compileFunctionDef(string $rest, string $raw, array &$stack): string
    {
        $attrs = $this->parseAttributes($rest);
        $name = trim((string)($attrs['name'] ?? ''), '\'"');
        if ($name === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            return $raw;
        }

        $defaults = [];
        foreach ($attrs as $key => $value) {
            if ($key === 'name' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }
            $src = trim((string)$value);
            $code = $this->compileValue($src, $stack);
            if (preg_match('/^\$[A-Za-z_][A-Za-z0-9_]*$/', $src)) {
                $code = '(' . $code . ' ?? null)';
            }
            $defaults[] = var_export($key, true) . ' => ' . $code;
        }

        $stack[] = ['type' => 'function', 'name' => $name];
        $id = ++$this->blockSeq;
        $defaultsVar = '$__tpl_fn_defaults_' . $id;
        return '<?php ' . $defaultsVar . ' = [' . implode(', ', $defaults) . ']; '
            . '$__tpl_funcs[' . var_export($name, true) . '] = function(array $__tpl_args = []) use (&$__tpl_funcs, ' . $defaultsVar . ') { '
            . '$__tpl_args = array_merge(' . $defaultsVar . ', $__tpl_args); '
            . 'extract($__tpl_args, EXTR_SKIP); ob_start(); ?>';
    }

    /**
     * {call name="menu" level=2 assign="html"}
     */
    private function compileCall(string $rest, string $raw, array $stack): string
    {
        $attrs = $this->parseAttributes($rest);
        $name = trim((string)($attrs['name'] ?? ''), '\'"');
        if ($name === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            return $raw;
        }

        $args = [];
        foreach ($attrs as $key => $value) {
            if (in_array($key, ['name', 'assign'], true) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }
            $args[] = var_export($key, true) . ' => ' . $this->compileValue((string)$value, $stack);
        }
        $argsCode = '[' . implode(', ', $args) . ']';
        $invoke = '(isset($__tpl_funcs[' . var_export($name, true) . ']) ? ($__tpl_funcs[' . var_export($name, true) . '])(' . $argsCode . ') : \'\')';

        $assign = trim((string)($attrs['assign'] ?? ''), '\'"');
        if ($assign !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $assign)) {
            return '<?php $' . $assign . ' = ' . $invoke . '; ?>';
        }
        return '<?= ' . $invoke . ' ?>';
    }

    /**
     * {counter name="x" start=1 print=true assign="n" direction="up"}
     */
    private function compileCounter(string $rest, string $raw, array $stack): string
    {
        $attrs = $this->parseAttributes($rest);
        $name = trim((string)($attrs['name'] ?? 'default'), '\'"');
        if ($name === '') {
            $name = 'default';
        }
        $nameCode = var_export($name, true);
        $start = isset($attrs['start']) ? $this->compileValue((string)$attrs['start'], $stack) : '1';
        $direction = strtolower(trim((string)($attrs['direction'] ?? 'up'), '\'"'));
        $delta = $direction === 'down' ? '-1' : '1';
        $assign = trim((string)($attrs['assign'] ?? ''), '\'"');
        $print = !isset($attrs['print']) || !in_array(strtolower(trim((string)$attrs['print'], '\'"')), ['false', '0', 'no'], true);

        $code = '<?php if (!isset($__tpl_counters[' . $nameCode . '])) { $__tpl_counters[' . $nameCode . '] = (int)(' . $start . '); } '
            . 'else { $__tpl_counters[' . $nameCode . '] += ' . $delta . '; } '
            . '$__tpl_counter_value = $__tpl_counters[' . $nameCode . ']; ?>';

        if ($assign !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $assign)) {
            $code .= '<?php $' . $assign . ' = $__tpl_counter_value; ?>';
            if (!$print) {
                return $code;
            }
        }
        return $print ? $code . '<?= $__tpl_counter_value ?>' : $code;
    }

    /**
     * {math equation="x + y*2" x=1 y=2 format="%d" assign="v"}
     */
    private function compileMath(string $rest, string $raw, array $stack): string
    {
        $attrs = $this->parseAttributes($rest);
        if (!isset($attrs['equation'])) {
            return $raw;
        }
        $vars = [];
        foreach ($attrs as $key => $value) {
            if (in_array($key, ['equation', 'format', 'assign'], true) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }
            $vars[] = var_export($key, true) . ' => ' . $this->compileValue((string)$value, $stack);
        }
        $equation = $this->compileAttribute((string)$attrs['equation'], $stack);
        $format = isset($attrs['format']) ? $this->compileAttribute((string)$attrs['format'], $stack) : "''";
        $call = self::CLS . '::math(' . $equation . ', [' . implode(', ', $vars) . '], ' . $format . ')';
        $assign = trim((string)($attrs['assign'] ?? ''), '\'"');
        if ($assign !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $assign)) {
            return '<?php $' . $assign . ' = ' . $call . '; ?>';
        }
        return '<?= ' . $call . ' ?>';
    }

    /**
     * {html_options options=$list selected=$id name="cat"}
     */
    private function compileHtmlOptions(string $rest, string $raw, array $stack): string
    {
        $attrs = $this->parseAttributes($rest);
        $allowed = ['options', 'values', 'output', 'selected', 'name', 'multiple', 'class', 'id', 'size', 'disabled'];
        $data = [];
        foreach ($attrs as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $data[] = var_export($key, true) . ' => ' . $this->compileValue((string)$value, $stack);
            }
        }
        return '<?= ' . self::CLS . '::htmlOptions([' . implode(', ', $data) . ']) ?>';
    }

    /**
     * {html_checkboxes name="x" options=$list selected=$sel separator="<br>"}
     */
    private function compileHtmlInputs(string $type, string $rest, string $raw, array $stack): string
    {
        $attrs = $this->parseAttributes($rest);
        $allowed = ['name', 'options', 'values', 'output', 'selected', 'separator', 'class', 'id', 'disabled', 'labels'];
        $data = [];
        foreach ($attrs as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $data[] = var_export($key, true) . ' => ' . $this->compileValue((string)$value, $stack);
            }
        }
        return '<?= ' . self::CLS . '::htmlInputs(' . var_export($type, true) . ', [' . implode(', ', $data) . ']) ?>';
    }

    /**
     * {capture name="x"}
     */
    private function compileCaptureOpen(string $rest, array &$stack): string
    {
        $attrs = $this->parseAttributes($rest);
        $name = trim((string) ($attrs['name'] ?? '__tpl_capture'), '\'"');
        if ($name === '') {
            $name = '__tpl_capture';
        }
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            $name = '__tpl_capture';
        }
        $stack[] = ['type' => 'capture', 'name' => $name];
        return '<?php ob_start(); ?>';
    }

    /**
     * {assign}
     */
    private function compileAssign(string $rest, string $raw, array $stack): string
    {
        $attrs = $this->parseAttributes($rest);
        $var = '';
        $value = '';

        if (isset($attrs['var'])) {
            $var = $this->normalizeVarName((string) $attrs['var']);
            $value = (string) ($attrs['value'] ?? '');
        } else {
            // {assign "x" $value}
            $args = $this->splitTopLevel($rest, ' ');
            if (count($args) >= 2) {
                $var = $this->normalizeVarName($args[0]);
                $value = implode(' ', array_slice($args, 1));
            }
        }

        if ($var === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $var)) {
            return $raw;
        }

        $code = $this->compileValue($value, $stack);
        $scope = trim((string) ($attrs['scope'] ?? ''), '\'"');
        if ($scope === 'global') {
            return '<?php $GLOBALS[' . var_export($var, true) . '] = ' . $code . '; ?>';
        }
        return '<?php $' . $var . ' = ' . $code . '; ?>';
    }

    /**
     * {include file="x" assign="y"}
     */
    private function compileInclude(string $rest, string $fromDir, string $raw, array $stack): string
    {
        $attrs = $this->parseAttributes($rest);
        if (!isset($attrs['file'])) {
            return $raw;
        }
        $nameCode = $this->compileAttribute($attrs['file'], $stack);

        // Attributes other than file / assign / caching params are passed as variables into the included template.
        $extra = [];
        foreach ($attrs as $key => $value) {
            if (in_array($key, ['file', 'assign', 'cache_id', 'compile_id', 'caching', 'cache_lifetime', 'scope'], true)) {
                continue;
            }
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }
            $extra[] = var_export($key, true) . ' => ' . $this->compileAttribute((string)$value, $stack);
        }
        $varsCode = $extra === []
            ? 'get_defined_vars()'
            : 'array_merge(get_defined_vars(), [' . implode(', ', $extra) . '])';
        $call = '$__tpl->inc(' . $nameCode . ', ' . $varsCode . ', ' . var_export($fromDir, true) . ')';

        $assign = trim((string) ($attrs['assign'] ?? ''), '\'"');
        if ($assign !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $assign)) {
            return '<?php $' . $assign . ' = ' . $call . '; ?>';
        }
        return '<?= ' . $call . ' ?>';
    }

    /**
     * {cycle values="a,b" name="x"}
     */
    private function compileCycle(string $rest, string $raw, array $stack): string
    {
        $attrs = $this->parseAttributes($rest);
        if (!isset($attrs['values'])) {
            return $raw;
        }
        $values = $this->compileAttribute($attrs['values'], $stack);
        $name = trim((string) ($attrs['name'] ?? 'default'), '\'"');
        $name = $name === '' ? 'default' : $name;
        return '<?= self::cycle(' . $values . ', ' . var_export($name, true) . ') ?>';
    }

    /**
     * Output tag {$expr|filter}
     */
    private function compileOutput(string $tag, array $stack): string
    {
        $tag = preg_replace('/\s+nofilter\s*$/i', '', trim($tag));
        [$base, $filters] = $this->splitModifiers($tag);

        if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*\((.*)\)$/s', trim($base), $m)) {
            $code = $this->compileFunction($m[1], $m[2], $stack);
            if ($code === null) {
                return '<?= ' . $this->esc($base) . ' ?>';
            }
        } else {
            $code = $this->compileValue($base, $stack);
        }

        foreach ($filters as $filter) {
            $code = $this->compileFilter($code, $filter, $stack);
        }
        return '<?= ' . $code . ' ?>';
    }

    /**
     * Function tag; returns a PHP expression; null for unknown functions.
     */
    private function compileFunction(string $name, string $argsRaw, array $stack): ?string
    {
        if ($name === 'date') {
            return self::CLS . '::dt(' . $this->compileArgs($argsRaw, $stack) . ')';
        }
        if (in_array($name, self::OWN_FUNCS, true)) {
            return self::CLS . '::' . $name . '(' . $this->compileArgs($argsRaw, $stack) . ')';
        }
        if (in_array($name, self::NATIVE_FUNCS, true)) {
            return $name . '(' . $this->compileArgs($argsRaw, $stack) . ')';
        }
        return null;
    }

    /**
     * Function/modifier parameter list.
     */
    private function compileArgs(string $args, array $stack): string
    {
        $parts = $this->splitTopLevel($args, ',');
        $out = [];
        foreach ($parts as $part) {
            if (trim($part) === '') {
                continue;
            }
            $out[] = $this->compileValue($part, $stack);
        }
        return implode(', ', $out);
    }

    /**
     * Expression translation: variables, strings and Smarty word operators.
     */
    private function expr(string $code, array $stack = []): string
    {
        $code = trim($code);
        $out = '';
        $len = strlen($code);
        for ($i = 0; $i < $len;) {
            $c = $code[$i];

            if ($c === '"' || $c === "'") {
                $quote = $c;
                $start = $i;
                $i++;
                while ($i < $len) {
                    if ($code[$i] === '\\') {
                        $i += 2;
                        continue;
                    }
                    if ($code[$i] === $quote) {
                        $i++;
                        break;
                    }
                    $i++;
                }
                $out .= substr($code, $start, $i - $start);
                continue;
            }

            if ($c === '$') {
                $out .= $this->compileVariable($code, $i, $stack);
                continue;
            }

            // Smarty test suffixes: is even / is odd / is [not] div by N
            if (preg_match('/\Gis\s+(not\s+)?(even|odd)\b/i', $code, $m, 0, $i)) {
                $prev = $i > 0 ? $code[$i - 1] : '';
                if (!preg_match('/[A-Za-z0-9_$]/', $prev)) {
                    $not = trim((string)$m[1]) !== '';
                    $odd = strtolower($m[2]) === 'odd';
                    $out .= ' % 2 ' . (($not === $odd) ? '===' : '!==') . ' 0';
                    $i += strlen($m[0]);
                    continue;
                }
            }
            if (preg_match('/\Gis\s+(not\s+)?div\s+by\s+(\$[A-Za-z_][A-Za-z0-9_]*|[0-9]+(?:\.[0-9]+)?)/i', $code, $m, 0, $i)) {
                $prev = $i > 0 ? $code[$i - 1] : '';
                if (!preg_match('/[A-Za-z0-9_$]/', $prev)) {
                    $not = trim((string)$m[1]) !== '';
                    $value = $m[2][0] === '$' ? $this->expr($m[2], $stack) : $m[2];
                    $out .= ' % (' . $value . ') ' . ($not ? '!==' : '===') . ' 0';
                    $i += strlen($m[0]);
                    continue;
                }
            }

            // Smarty word operators.
            if (preg_match('/\G(eq|ne|neq|gt|ge|gte|lt|le|lte|and|or|not|mod)\b/i', $code, $m, 0, $i)) {
                $prev = $i > 0 ? $code[$i - 1] : '';
                if (!preg_match('/[A-Za-z0-9_$]/', $prev)) {
                    $word = strtolower($m[1]);
                    $replace = [
                        'eq' => '==', 'ne' => '!=', 'neq' => '!=',
                        'gt' => '>', 'ge' => '>=', 'gte' => '>=',
                        'lt' => '<', 'le' => '<=', 'lte' => '<=',
                        'and' => '&&', 'or' => '||', 'not' => '!', 'mod' => '%',
                    ][$word];
                    $out .= $replace;
                    $i += strlen($m[0]);
                    continue;
                }
            }

            $out .= $c;
            $i++;
        }
        return $out;
    }

    /**
     * Translate a variable path.
     * @param string $code Full expression.
     * @param int $i Current position (index of $).
     * @param array $stack Current block context.
     * @return string
     */
    private function compileVariable(string $code, int &$i, array $stack): string
    {
        $i++; // Skip $
        if (!preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $code, $m, 0, $i)) {
            return '$';
        }
        $name = $m[0];
        $i += strlen($name);

        if ($name === 'smarty') {
            return $this->compileSmartyVariable($code, $i, $stack);
        }

        $exprCode = '$' . $name;
        $len = strlen($code);
        while ($i < $len) {
            $c = $code[$i];

            if ($c === '@') {
                $i++;
                if (!preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $code, $m2, 0, $i)) {
                    break;
                }
                $i += strlen($m2[0]);
                $exprCode = $this->loopProperty($name, strtolower($m2[0]), $stack);
                continue;
            }

            if ($c === '-' && substr($code, $i, 2) === '->') {
                $i += 2;
                if (!preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $code, $m2, 0, $i)) {
                    break;
                }
                $prop = $m2[0];
                $i += strlen($prop);
                $exprCode = self::CLS . '::get(' . $exprCode . ', ' . var_export($prop, true) . ')';
                continue;
            }

            if ($c === '.') {
                $i++;
                if ($i < $len && $code[$i] === '$') {
                    $keyCode = $this->compileVariable($code, $i, $stack);
                    $exprCode = self::CLS . '::pick(' . $exprCode . ', ' . $keyCode . ')';
                    continue;
                }
                if (preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $code, $m2, 0, $i)) {
                    $prop = $m2[0];
                    $i += strlen($prop);
                    $exprCode = self::CLS . '::get(' . $exprCode . ', ' . var_export($prop, true) . ')';
                    continue;
                }
                if (preg_match('/\G[0-9]+/', $code, $m2, 0, $i)) {
                    $prop = $m2[0];
                    $i += strlen($prop);
                    $exprCode = self::CLS . '::get(' . $exprCode . ', ' . var_export($prop, true) . ')';
                    continue;
                }
                break;
            }

            if ($c === '[') {
                $rawKey = $this->readBracket($code, $i);
                if ($rawKey === null) {
                    break;
                }
                $exprCode = self::CLS . '::pick(' . $exprCode . ', ' . $this->compileKey($rawKey, $stack) . ')';
                continue;
            }

            break;
        }

        return $exprCode;
    }

    /**
     * {$smarty.*}
     */
    private function compileSmartyVariable(string $code, int &$i, array $stack): string
    {
        $path = [];
        $len = strlen($code);
        while ($i < $len) {
            $c = $code[$i];
            if ($c === '.') {
                $i++;
                if ($i < $len && $code[$i] === '$') {
                    $path[] = ['key', $this->compileVariable($code, $i, $stack)];
                    continue;
                }
                if (preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $code, $m, 0, $i)) {
                    $path[] = ['prop', $m[0]];
                    $i += strlen($m[0]);
                    continue;
                }
                if (preg_match('/\G[0-9]+/', $code, $m, 0, $i)) {
                    $path[] = ['prop', $m[0]];
                    $i += strlen($m[0]);
                    continue;
                }
                break;
            }
            if ($c === '[') {
                $raw = $this->readBracket($code, $i);
                if ($raw === null) {
                    break;
                }
                $path[] = ['key', $this->compileKey($raw, $stack)];
                continue;
            }
            break;
        }

        $root = $path[0] ?? null;
        if ($root === null || $root[0] !== 'prop') {
            return 'null';
        }
        $name = strtolower($root[1]);
        $rest = array_slice($path, 1);

        if ($name === 'now') {
            return 'time()';
        }
        if ($name === 'template') {
            return self::CLS . '::get($site, \'meta.template\')';
        }
        if ($name === 'const') {
            $constant = '';
            if (isset($rest[0]) && $rest[0][0] === 'prop') {
                $constant = $rest[0][1];
            }
            return $constant === '' ? 'null' : '(defined(' . var_export($constant, true) . ') ? constant(' . var_export($constant, true) . ') : null)';
        }
        if ($name === 'capture') {
            $capture = isset($rest[0]) && $rest[0][0] === 'prop' ? $rest[0][1] : '';
            return $capture !== '' ? '$' . $capture : 'null';
        }
        if ($name === 'foreach') {
            $loopName = isset($rest[0]) && $rest[0][0] === 'prop' ? $rest[0][1] : '';
            $prop = isset($rest[1]) && $rest[1][0] === 'prop' ? $rest[1][1] : '';
            return $this->namedLoopProperty($loopName, strtolower($prop), $stack);
        }
        if ($name === 'section') {
            $sectionName = isset($rest[0]) && $rest[0][0] === 'prop' ? $rest[0][1] : '';
            $prop = isset($rest[1]) && $rest[1][0] === 'prop' ? $rest[1][1] : '';
            return $this->namedSectionProperty($sectionName, strtolower($prop), $stack);
        }

        $super = [
            'get' => '$_GET', 'post' => '$_POST', 'request' => '$_REQUEST',
            'cookies' => '$_COOKIE', 'session' => '$_SESSION', 'server' => '$_SERVER',
            'env' => '$_ENV',
        ][$name] ?? null;
        if ($super === null) {
            return 'null';
        }
        $exprCode = $super;
        foreach ($rest as $seg) {
            if ($seg[0] === 'prop') {
                $exprCode = self::CLS . '::get(' . $exprCode . ', ' . var_export($seg[1], true) . ')';
            } else {
                $exprCode = self::CLS . '::pick(' . $exprCode . ', ' . $seg[1] . ')';
            }
        }
        return $exprCode;
    }

    /**
     * Loop attributes: $item@index
     */
    private function loopProperty(string $var, string $prop, array $stack): string
    {
        foreach (array_reverse($stack) as $ctx) {
            if ($ctx['type'] !== 'foreach' || ($ctx['item'] ?? '') !== $var) {
                continue;
            }
            return $this->loopPropertyCode($ctx, $prop);
        }
        return 'null';
    }

    /**
     * Loop-attribute code.
     */
    private function loopPropertyCode(array $ctx, string $prop): string
    {
        $id = (string) ($ctx['id'] ?? '');
        $iVar = '$__tpl_i_' . $id;
        $totalVar = '$__tpl_total_' . $id;
        $keyVar = $ctx['keyVar'] ?? '$__tpl_key_' . $id;
        switch ($prop) {
            case 'index':
                return '(' . $iVar . ' - 1)';
            case 'iteration':
            case 'rownum':
                return $iVar;
            case 'first':
                return '(' . $iVar . ' === 1)';
            case 'last':
                return '(' . $iVar . ' === ' . $totalVar . ')';
            case 'total':
                return $totalVar;
            case 'key':
                return $keyVar;
            case 'show':
                return 'true';
            default:
                return 'null';
        }
    }

    /**
     * Named foreach attribute: {$smarty.foreach.list.index}
     */
    private function namedLoopProperty(string $name, string $prop, array $stack): string
    {
        foreach (array_reverse($stack) as $ctx) {
            if ($ctx['type'] === 'foreach' && ($ctx['name'] ?? '') === $name) {
                return $this->loopPropertyCode($ctx, $prop);
            }
        }
        return 'null';
    }

    /**
     * Named section attribute: {$smarty.section.i.index}
     */
    private function namedSectionProperty(string $name, string $prop, array $stack): string
    {
        foreach (array_reverse($stack) as $ctx) {
            if ($ctx['type'] !== 'section' || ($ctx['name'] ?? '') !== $name) {
                continue;
            }
            $index = $ctx['indexVar'];
            $count = $ctx['countVar'];
            $total = $ctx['totalVar'];
            $step = $ctx['stepVar'];
            $max = $ctx['maxVar'];
            switch ($prop) {
                case 'index':
                    return $index;
                case 'iteration':
                case 'rownum':
                    return $count;
                case 'total':
                    return $total;
                case 'first':
                    return '(' . $count . ' === 1)';
                case 'last':
                    return '(' . $index . ' + ' . $step . ' >= ' . $total . ' || (' . $max . ' > 0 && ' . $count . ' >= ' . $max . '))';
                case 'index_prev':
                    return '(' . $index . ' - ' . $step . ')';
                case 'index_next':
                    return '(' . $index . ' + ' . $step . ')';
                case 'loop':
                    return $ctx['loopVar'];
                default:
                    return 'null';
            }
        }
        return 'null';
    }

    /**
     * Read the key inside []; i points at [
     */
    private function readBracket(string $code, int &$i): ?string
    {
        $len = strlen($code);
        $depth = 0;
        $start = $i + 1;
        for ($j = $i; $j < $len; $j++) {
            $c = $code[$j];
            if ($c === '[') {
                $depth++;
                continue;
            }
            if ($c === ']') {
                $depth--;
                if ($depth === 0) {
                    $raw = substr($code, $start, $j - $start);
                    $i = $j + 1;
                    return $raw;
                }
            }
        }
        return null;
    }

    /**
     * Translate array indexes; a section name maps directly to the section's index variable.
     */
    private function compileKey(string $raw, array $stack): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return 'null';
        }
        if (preg_match('/^\$/', $raw)) {
            return $this->expr($raw, $stack);
        }
        if (preg_match('/^-?[0-9]+$/', $raw) || preg_match('/^([\'"]).*\1$/s', $raw)) {
            return $raw;
        }
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $raw)) {
            foreach (array_reverse($stack) as $ctx) {
                if ($ctx['type'] === 'section' && ($ctx['name'] ?? '') === $raw) {
                    return $ctx['indexVar'];
                }
            }
            return var_export($raw, true);
        }
        return $this->expr($raw, $stack);
    }

    /**
     * Normalize a variable name: item / $item
     */
    private function normalizeVarName(string $name): string
    {
        $name = trim($name);
        $name = ltrim($name, '$');
        $name = trim($name, '\'"');
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) ? $name : 'item';
    }

    /**
     * Attribute value: quoted values are strings, otherwise expressions.
     */
    private function compileAttribute(string $value, array $stack): string
    {
        $value = trim($value);
        if ($value === '') {
            return "''";
        }
        if (($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0]) {
            return var_export(substr($value, 1, -1), true);
        }
        return $this->compileValue($value, $stack);
    }

    /**
     * Attribute list: key="value" key='value' key=value
     * @return array<string,string>
     */
    private function parseAttributes(string $str): array
    {
        $attrs = [];
        if (!preg_match_all('/([A-Za-z_][A-Za-z0-9_]*)\s*=\s*/', $str, $matches, PREG_OFFSET_CAPTURE)) {
            return $attrs;
        }
        $count = count($matches[0]);
        for ($i = 0; $i < $count; $i++) {
            $key = $matches[1][$i][0];
            $start = $matches[0][$i][1] + strlen($matches[0][$i][0]);
            $end = $i + 1 < $count ? $matches[0][$i + 1][1] : strlen($str);
            $value = trim(substr($str, $start, max(0, $end - $start)));
            $attrs[$key] = $value;
        }
        return $attrs;
    }

    /**
     * Split on top-level separators, ignoring separators inside strings/parentheses.
     * @return string[]
     */
    private function splitTopLevel(string $str, string $delim): array
    {
        $parts = [];
        $start = 0;
        $len = strlen($str);
        $quote = null;
        $depth = 0;
        for ($i = 0; $i < $len; $i++) {
            $c = $str[$i];
            if ($quote !== null) {
                if ($c === '\\') {
                    $i++;
                    continue;
                }
                if ($c === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $quote = $c;
                continue;
            }
            if ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
                continue;
            }
            if ($c === ')' || $c === ']' || $c === '}') {
                $depth = max(0, $depth - 1);
                continue;
            }
            if ($depth === 0 && $c === $delim) {
                $parts[] = substr($str, $start, $i - $start);
                $start = $i + 1;
            }
        }
        $parts[] = substr($str, $start);
        return $parts;
    }

    /**
     * Split the output expression from the modifier chain.
     * @return array{0:string,1:string[]}
     */
    private function splitModifiers(string $tag): array
    {
        $parts = [];
        $start = 0;
        $len = strlen($tag);
        $quote = null;
        $depth = 0;
        for ($i = 0; $i < $len; $i++) {
            $c = $tag[$i];
            if ($quote !== null) {
                if ($c === '\\') {
                    $i++;
                    continue;
                }
                if ($c === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $quote = $c;
                continue;
            }
            if ($c === '(' || $c === '[') {
                $depth++;
                continue;
            }
            if ($c === ')' || $c === ']') {
                $depth = max(0, $depth - 1);
                continue;
            }
            if ($depth === 0 && $c === '|') {
                // Do not treat || as a modifier separator.
                if (($i + 1 < $len && $tag[$i + 1] === '|') || ($i > 0 && $tag[$i - 1] === '|')) {
                    continue;
                }
                $parts[] = substr($tag, $start, $i - $start);
                $start = $i + 1;
            }
        }
        $parts[] = substr($tag, $start);
        $base = trim((string) array_shift($parts));
        $filters = [];
        foreach ($parts as $p) {
            if (trim($p) !== '') {
                $filters[] = trim($p);
            }
        }
        return [$base, $filters];
    }

    /**
     * Expression plus modifiers.
     */
    private function compileValue(string $code, array $stack): string
    {
        [$base, $filters] = $this->splitModifiers(trim($code));
        if ($base === '') {
            $code = "''";
        } elseif (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*\((.*)\)$/s', $base, $m)) {
            $func = $this->compileFunction($m[1], $m[2], $stack);
            $code = $func ?? $this->expr($base, $stack);
        } else {
            $code = $this->expr($base, $stack);
        }
        foreach ($filters as $filter) {
            $code = $this->compileFilter($code, $filter, $stack);
        }
        return $code;
    }

    /**
     * Modifier translation.
     */
    private function compileFilter(string $expr, string $spec, array $stack): string
    {
        $spec = trim($spec);
        if ($spec === '') {
            return $expr;
        }
        $pos = $this->firstTopLevelColon($spec);
        $name = strtolower($pos === false ? $spec : substr($spec, 0, $pos));
        $argsRaw = $pos === false ? '' : substr($spec, $pos + 1);
        $args = $argsRaw === '' ? [] : $this->splitTopLevel($argsRaw, ':');
        $compiledArgs = [];
        foreach ($args as $arg) {
            $compiledArgs[] = $this->compileFilterArg($arg, $stack);
        }

        $arg0 = $compiledArgs[0] ?? "''";
        $arg1 = $compiledArgs[1] ?? "''";
        $arg2 = $compiledArgs[2] ?? "''";
        $mode = $this->literalString($args[0] ?? '');

        switch ($name) {
            case 'escape':
            case 'esc':
                if ($mode === 'url') {
                    return 'urlencode((string)(' . $expr . '))';
                }
                if ($mode === 'urlpathinfo') {
                    return "str_replace('%2F', '/', urlencode((string)(" . $expr . ')))';
                }
                if ($mode === 'javascript' || $mode === 'js') {
                    return 'json_encode(' . $expr . ', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)';
                }
                if ($mode === 'quotes') {
                    return 'addslashes((string)(' . $expr . '))';
                }
                if ($mode === 'htmlall') {
                    return 'htmlentities((string)(' . $expr . '), ENT_QUOTES, \'UTF-8\')';
                }
                if ($mode === 'hex') {
                    return self::CLS . '::hex((string)(' . $expr . '))';
                }
                if ($mode === 'hexentity') {
                    return self::CLS . '::hexEntity((string)(' . $expr . '))';
                }
                if ($mode === 'mail') {
                    return "preg_replace('/@/', ' [AT] ', (string)(" . $expr . '))';
                }
                return 'htmlspecialchars((string)(' . $expr . '), ENT_QUOTES, \'UTF-8\')';

            case 'default':
                $fallback = $arg0;
                return '(empty(' . $expr . ') ? ' . $fallback . ' : (' . $expr . '))';

            case 'count':
                return self::CLS . '::fcount(' . $expr . ')';

            case 'nl2br':
                return 'nl2br((string)(' . $expr . '))';

            case 'truncate':
                $len = $arg0 === "''" ? '80' : $arg0;
                $suffix = $arg1 === "''" ? "'…'" : $arg1;
                return self::CLS . '::cut(' . $expr . ', (int)(' . $len . '), (string)(' . $suffix . '))';

            case 'upper':
                return 'mb_strtoupper((string)(' . $expr . '), \'UTF-8\')';

            case 'lower':
                return 'mb_strtolower((string)(' . $expr . '), \'UTF-8\')';

            case 'capitalize':
                return 'mb_convert_case((string)(' . $expr . '), MB_CASE_TITLE, \'UTF-8\')';

            case 'strip_tags':
                return 'strip_tags((string)(' . $expr . '))';

            case 'date_format':
                $format = $this->literalString($args[0] ?? 'Y-m-d');
                return self::CLS . '::dt(' . var_export($this->strftimeToDate($format), true) . ', ' . $expr . ')';

            case 'number_format':
                $decimals = $arg0 === "''" ? '0' : $arg0;
                $decPoint = $arg1 === "''" ? "'.'" : $arg1;
                $thousands = $arg2 === "''" ? "','" : $arg2;
                return 'number_format((float)(' . $expr . '), (int)(' . $decimals . '), (string)(' . $decPoint . '), (string)(' . $thousands . '))';

            case 'replace':
                return 'str_replace((string)(' . $arg0 . '), (string)(' . $arg1 . '), (string)(' . $expr . '))';

            case 'regex_replace':
                return 'preg_replace(' . $arg0 . ', (string)(' . $arg1 . '), (string)(' . $expr . '))';

            case 'cat':
                return '(string)(' . $expr . ') . (string)(' . $arg0 . ')';

            case 'indent':
                $num = $arg0 === "''" ? '4' : $arg0;
                return self::CLS . '::indent(' . $expr . ', (int)(' . $num . '))';

            case 'count_characters':
                return 'mb_strlen((string)(' . $expr . '), \'UTF-8\')';

            case 'count_words':
                return self::CLS . '::wordCount(' . $expr . ')';

            case 'wordwrap':
                $width = $arg0 === "''" ? '80' : $arg0;
                return 'wordwrap((string)(' . $expr . '), (int)(' . $width . '), "\\n", true)';

            case 'spacify':
                return self::CLS . '::spacify(' . $expr . ')';

            case 'unescape':
                return 'htmlspecialchars_decode((string)(' . $expr . '), ENT_QUOTES)';

            case 'urlencode':
                return 'urlencode((string)(' . $expr . '))';

            case 'json_encode':
                return 'json_encode(' . $expr . ', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)';

            case 'debug_print_var':
                return 'print_r(' . $expr . ', true)';

            default:
                // Unimplemented modifiers keep the original value without raising an error.
                return $expr;
        }
    }

    /**
     * Modifier arguments: strings are kept literally; variables/numbers go through expression parsing.
     */
    private function compileFilterArg(string $arg, array $stack): string
    {
        $arg = trim($arg);
        if ($arg === '') {
            return "''";
        }
        if (($arg[0] === '"' || $arg[0] === "'") && substr($arg, -1) === $arg[0]) {
            return $arg;
        }
        if (preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/', $arg) || in_array(strtolower($arg), ['true', 'false', 'null'], true)) {
            return $arg;
        }
        if ($arg[0] === '$') {
            return $this->expr($arg, $stack);
        }
        return var_export($arg, true);
    }

    /**
     * Strip quotes and take the literal value.
     */
    private function literalString(string $value): string
    {
        $value = trim($value);
        if ($value !== '' && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0]) {
            return substr($value, 1, -1);
        }
        return $value;
    }

    /**
     * The first top-level colon.
     */
    private function firstTopLevelColon(string $str): int|false
    {
        $len = strlen($str);
        $quote = null;
        $depth = 0;
        for ($i = 0; $i < $len; $i++) {
            $c = $str[$i];
            if ($quote !== null) {
                if ($c === '\\') {
                    $i++;
                    continue;
                }
                if ($c === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $quote = $c;
                continue;
            }
            if ($c === '(' || $c === '[') {
                $depth++;
                continue;
            }
            if ($c === ')' || $c === ']') {
                $depth = max(0, $depth - 1);
                continue;
            }
            if ($depth === 0 && $c === ':') {
                return $i;
            }
        }
        return false;
    }

    /**
     * Current top-of-stack type.
     */
    private function topIs(array $stack, string $type): bool
    {
        return $this->top($stack) !== null && $this->top($stack)['type'] === $type;
    }

    /**
     * Top of stack.
     */
    private function top(array $stack): ?array
    {
        return $stack === [] ? null : $stack[count($stack) - 1];
    }

    /**
     * Used by {$arr|count} in templates; compatible with arrays, Countable and strings.
     * @param mixed $value
     * @return int
     */
    public static function fcount($value): int
    {
        if (is_array($value) || $value instanceof \Countable) {
            return count($value);
        }
        return is_string($value) && $value !== '' ? 1 : 0;
    }

    /**
     * Truncate plain text by characters ({$content|truncate:120}) without tag processing.
     * @param mixed $value
     * @param int $len
     * @param string $etc
     * @return string
     */
    public static function cut($value, int $len = 80, string $etc = '…'): string
    {
        $text = trim((string) $value);
        if ($len <= 0 || mb_strlen($text, 'UTF-8') <= $len) {
            return $text;
        }
        return mb_substr($text, 0, $len, 'UTF-8') . $etc;
    }

    /**
     * Resolve a value level by level: arrays, object properties, zero-arg methods, Eloquent attributes and relations are all supported; null when unavailable.
     * @param mixed $target
     * @param string $path Dot path, e.g. title / category.name / link.
     * @return mixed
     */
    public static function get($target, string $path)
    {
        if ($path === '') {
            return $target;
        }
        foreach (explode('.', $path) as $seg) {
            $target = self::segment($target, $seg);
            if ($target === null) {
                return null;
            }
        }
        return $target;
    }

    /**
     * Dynamic index: arrays, ArrayAccess and object properties are all supported.
     * @param mixed $target
     * @param mixed $key
     * @return mixed
     */
    public static function pick($target, $key)
    {
        if (is_array($target)) {
            return $target[$key] ?? null;
        }
        if ($target instanceof \ArrayAccess) {
            return isset($target[$key]) ? $target[$key] : null;
        }
        if (is_object($target)) {
            if (is_string($key)) {
                return self::segment($target, $key);
            }
            return null;
        }
        return null;
    }

    /**
     * Resolve one level.
     * @param mixed $target
     * @param string $seg
     * @return mixed
     */
    private static function segment($target, string $seg)
    {
        if (is_array($target)) {
            return $target[$seg] ?? null;
        }
        // Eloquent model: attribute -> loaded relation -> zero-arg method. Do not use offsetExists directly,
        // Otherwise getAttribute would treat ordinary methods such as link() as relation methods and throw LogicException.
        if ($target instanceof \Illuminate\Database\Eloquent\Model) {
            $attrs = $target->getAttributes();
            if (array_key_exists($seg, $attrs)) {
                return $attrs[$seg];
            }
            $relations = $target->getRelations();
            if (array_key_exists($seg, $relations)) {
                return $relations[$seg];
            }
            return self::callMethod($target, $seg);
        }
        if (is_object($target)) {
            $value = self::callMethod($target, $seg);
            if ($value !== null) {
                return $value;
            }
            if ($target instanceof \ArrayAccess && isset($target[$seg])) {
                return $target[$seg];
            }
            return isset($target->{$seg}) ? $target->{$seg} : null;
        }
        return null;
    }

    /**
     * Call a zero-arg public method; relation methods return the relation result.
     * @param object $target
     * @param string $seg
     * @return mixed
     */
    private static function callMethod($target, string $seg)
    {
        if (!method_exists($target, $seg)) {
            return null;
        }
        $method = new \ReflectionMethod($target, $seg);
        if (!$method->isPublic() || $method->isStatic() || $method->getNumberOfRequiredParameters() > 0) {
            return null;
        }
        $value = $target->{$seg}();
        if ($value instanceof \Illuminate\Database\Eloquent\Relations\Relation) {
            return $value->getResults();
        }
        return $value;
    }

    /**
     * Date formatting compatible with Carbon / timestamps / date strings; {date('Y-m-d', $article.created_at)}
     * @param string $format
     * @param mixed $value Empty means the current time.
     * @return string
     */
    public static function dt(string $format, $value = null): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format($format);
        }
        if ($value === null || $value === '') {
            return date($format);
        }
        if (is_numeric($value)) {
            return date($format, (int) $value);
        }
        $ts = strtotime((string) $value);
        return $ts === false ? '' : date($format, $ts);
    }

    /**
     * Escape output.
     * @param mixed $value
     * @return string
     */
    public static function esc($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Strip tags then truncate output (used for titles, summaries and comment content).
     * @param mixed $html
     * @param int $len 0 means no truncation.
     * @param string $suffix
     * @return string
     */
    public static function text($html, int $len = 0, string $suffix = '...'): string
    {
        $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $html)));
        if ($len > 0 && mb_strlen($plain, 'UTF-8') > $len) {
            $plain = mb_substr($plain, 0, $len, 'UTF-8') . $suffix;
        }
        return htmlspecialchars($plain, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Output as-is (body HTML).
     * @param mixed $value
     * @return string
     */
    public static function raw($value): string
    {
        return (string) $value;
    }

    /**
     * Plugin static-asset URL, e.g. {asset('css/smarty-default.css')}
     */
    public static function asset(string $path): string
    {
        return '/app/toolcms/' . ltrim(str_replace('\\', '/', $path), '/');
    }

    /**
     * {math} evaluates a simple expression; variables have already been compiled into values by the template compiler.
     * @param string $equation
     * @param array $vars
     * @param string $format
     * @return string
     */
    public static function math(string $equation, array $vars = [], string $format = ''): string
    {
        $expr = preg_replace_callback('/\$?[A-Za-z_][A-Za-z0-9_]*/', static function (array $m) use ($vars): string {
            $key = ltrim($m[0], '$');
            return array_key_exists($key, $vars) ? (string)(float)$vars[$key] : '0';
        }, $equation);
        if ($expr === null || !preg_match('/^[0-9+\-*\/%(). ,]+$/', $expr)) {
            return '';
        }
        $result = self::evaluateArithmetic($expr);
        if ($result === null) {
            return '';
        }
        if ($format !== '') {
            return (string)sprintf($format, $result);
        }
        return is_float($result) && floor($result) != $result
            ? rtrim(rtrim(number_format((float)$result, 6, '.', ''), '0'), '.')
            : (string)$result;
    }

    /**
     * Safe arithmetic expression evaluation (for {math} only): only numbers, + - * / %, parentheses, unary signs and decimals are allowed;
     * returns null on illegal characters, unclosed parentheses, division by zero, etc. Pure parsing replaces eval to avoid dynamic-code-execution warnings.
     */
    private static function evaluateArithmetic(string $expr): ?float
    {
        $len = strlen($expr);
        $pos = 0;
        $value = self::aeExpr($expr, $len, $pos);
        if ($value === null) {
            return null;
        }
        self::aeSkip($expr, $len, $pos);
        return $pos === $len ? $value : null;
    }

    private static function aeSkip(string $expr, int $len, int &$pos): void
    {
        while ($pos < $len && ($expr[$pos] === ' ' || $expr[$pos] === ',' || $expr[$pos] === "\t")) {
            $pos++;
        }
    }

    private static function aeExpr(string $expr, int $len, int &$pos): ?float
    {
        $left = self::aeTerm($expr, $len, $pos);
        if ($left === null) {
            return null;
        }
        while (true) {
            self::aeSkip($expr, $len, $pos);
            if ($pos >= $len || !in_array($expr[$pos], ['+', '-'], true)) {
                return $left;
            }
            $op = $expr[$pos];
            $pos++;
            $right = self::aeTerm($expr, $len, $pos);
            if ($right === null) {
                return null;
            }
            $left = $op === '+' ? $left + $right : $left - $right;
        }
    }

    private static function aeTerm(string $expr, int $len, int &$pos): ?float
    {
        $left = self::aeFactor($expr, $len, $pos);
        if ($left === null) {
            return null;
        }
        while (true) {
            self::aeSkip($expr, $len, $pos);
            if ($pos >= $len || !in_array($expr[$pos], ['*', '/', '%'], true)) {
                return $left;
            }
            $op = $expr[$pos];
            $pos++;
            $right = self::aeFactor($expr, $len, $pos);
            if ($right === null) {
                return null;
            }
            if ($op === '*') {
                $left *= $right;
            } elseif ($op === '/') {
                if ($right == 0) {
                    return null;
                }
                $left /= $right;
            } else {
                if ($right == 0) {
                    return null;
                }
                $left = fmod($left, $right);
            }
        }
    }

    private static function aeFactor(string $expr, int $len, int &$pos): ?float
    {
        self::aeSkip($expr, $len, $pos);
        if ($pos >= $len) {
            return null;
        }
        $c = $expr[$pos];
        if ($c === '+') {
            $pos++;
            return self::aeFactor($expr, $len, $pos);
        }
        if ($c === '-') {
            $pos++;
            $v = self::aeFactor($expr, $len, $pos);
            return $v === null ? null : -$v;
        }
        if ($c === '(') {
            $pos++;
            $v = self::aeExpr($expr, $len, $pos);
            if ($v === null) {
                return null;
            }
            self::aeSkip($expr, $len, $pos);
            if ($pos >= $len || $expr[$pos] !== ')') {
                return null;
            }
            $pos++;
            return $v;
        }
        $start = $pos;
        $hasDigit = false;
        while ($pos < $len && (ctype_digit($expr[$pos]) || $expr[$pos] === '.')) {
            $hasDigit = $hasDigit || ctype_digit($expr[$pos]);
            $pos++;
        }
        if (!$hasDigit || $start === $pos) {
            return null;
        }
        $num = substr($expr, $start, $pos - $start);
        if (!preg_match('/^\d+\.?\d*$|^\.\d+$/', $num)) {
            return null;
        }
        return (float)$num;
    }

    /**
     * {html_options}: output an option list; when name is given it is automatically wrapped in select.
     * @param array $data
     * @return string
     */
    public static function htmlOptions(array $data): string
    {
        $pairs = self::optionPairs($data);
        if ($pairs === []) {
            return '';
        }
        $selected = $data['selected'] ?? null;
        $selectedList = is_array($selected) ? array_map('strval', $selected) : [(string)$selected];
        $name = (string)($data['name'] ?? '');
        $multiple = self::truthy($data['multiple'] ?? false);

        $attrs = '';
        foreach (['class', 'id'] as $key) {
            if (isset($data[$key]) && (string)$data[$key] !== '') {
                $attrs .= ' ' . $key . '="' . self::esc((string)$data[$key]) . '"';
            }
        }
        if (isset($data['size']) && (int)$data['size'] > 0) {
            $attrs .= ' size="' . (int)$data['size'] . '"';
        }
        if (self::truthy($data['disabled'] ?? false)) {
            $attrs .= ' disabled';
        }

        $html = '';
        if ($name !== '') {
            $html .= '<select name="' . self::esc($name) . '"' . ($multiple ? ' multiple' : '') . $attrs . '>';
        }
        foreach ($pairs as $value => $label) {
            $isSelected = in_array((string)$value, $selectedList, true);
            $html .= '<option value="' . self::esc((string)$value) . '"' . ($isSelected ? ' selected' : '') . '>'
                . self::esc((string)$label) . '</option>';
        }
        if ($name !== '') {
            $html .= '</select>';
        }
        return $html;
    }

    /**
     * {html_checkboxes} / {html_radios}
     * @param string $type
     * @param array $data
     * @return string
     */
    public static function htmlInputs(string $type, array $data): string
    {
        $pairs = self::optionPairs($data);
        if ($pairs === []) {
            return '';
        }
        $type = $type === 'html_radios' ? 'radio' : 'checkbox';
        $name = (string)($data['name'] ?? $type);
        $selected = $data['selected'] ?? null;
        $selectedList = is_array($selected) ? array_map('strval', $selected) : [(string)$selected];
        $separator = (string)($data['separator'] ?? '');
        $disabled = self::truthy($data['disabled'] ?? false);
        $attrs = '';
        foreach (['class', 'id'] as $key) {
            if (isset($data[$key]) && (string)$data[$key] !== '') {
                $attrs .= ' ' . $key . '="' . self::esc((string)$data[$key]) . '"';
            }
        }
        $items = [];
        foreach ($pairs as $value => $label) {
            $checked = in_array((string)$value, $selectedList, true);
            $items[] = '<input type="' . $type . '" name="' . self::esc($name) . '" value="' . self::esc((string)$value) . '"'
                . ($checked ? ' checked' : '') . ($disabled ? ' disabled' : '') . $attrs . '> '
                . self::esc((string)$label);
        }
        return implode($separator, $items);
    }

    /**
     * Normalize options / values+output into value => label.
     * @param array $data
     * @return array
     */
    private static function optionPairs(array $data): array
    {
        $options = $data['options'] ?? null;
        if (is_array($options) && $options !== []) {
            $pairs = [];
            foreach ($options as $key => $value) {
                if (is_int($key)) {
                    $pairs[(string)$value] = (string)$value;
                } else {
                    $pairs[(string)$key] = (string)$value;
                }
            }
            return $pairs;
        }
        $values = $data['values'] ?? [];
        $output = $data['output'] ?? [];
        if (!is_array($values)) {
            $values = [];
        }
        if (!is_array($output)) {
            $output = [];
        }
        $pairs = [];
        foreach (array_values($values) as $i => $value) {
            $pairs[(string)$value] = (string)($output[$i] ?? $value);
        }
        return $pairs;
    }

    /**
     * Loose boolean conversion.
     * @param mixed $value
     * @return bool
     */
    private static function truthy($value): bool
    {
        return $value === true || $value === 1 || $value === '1'
            || (is_string($value) && in_array(strtolower($value), ['true', 'yes', 'on', 'multiple'], true));
    }

    /**
     * {cycle}
     * @param mixed $values
     * @param string $name
     * @return string
     */
    public static function cycle($values, string $name = 'default'): string
    {
        $items = is_array($values) ? array_values($values) : explode(',', (string) $values);
        if ($items === []) {
            return '';
        }
        $index = self::$cycleState[$name] ?? 0;
        $value = $items[$index % count($items)] ?? '';
        self::$cycleState[$name] = $index + 1;
        return (string) $value;
    }

    /**
     * Indent multi-line text.
     * @param mixed $value
     * @param int $num
     * @return string
     */
    public static function indent($value, int $num = 4): string
    {
        $pad = str_repeat(' ', max(0, $num));
        return (string) preg_replace('/^/m', $pad, (string) $value);
    }

    /**
     * Word count.
     * @param mixed $value
     * @return int
     */
    public static function wordCount($value): int
    {
        $text = trim((string) $value);
        if ($text === '') {
            return 0;
        }
        return count(preg_split('/\s+/u', $text) ?: []);
    }

    /**
     * Insert spaces between characters.
     * @param mixed $value
     * @return string
     */
    public static function spacify($value): string
    {
        $chars = preg_split('//u', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode(' ', $chars);
    }

    /**
     * escape:'hex'
     * @param string $value
     * @return string
     */
    public static function hex(string $value): string
    {
        return (string) preg_replace_callback('/[^A-Za-z0-9]/', function ($m) {
            return '%' . strtoupper(bin2hex($m[0]));
        }, $value);
    }

    /**
     * escape:'hexentity'
     * @param string $value
     * @return string
     */
    public static function hexEntity(string $value): string
    {
        $chars = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = '';
        foreach ($chars as $char) {
            $code = mb_ord($char, 'UTF-8');
            $out .= '&#x' . strtoupper(dechex($code)) . ';';
        }
        return $out;
    }

    /**
     * Convert Smarty strftime-style format to PHP date format.
     */
    private function strftimeToDate(string $format): string
    {
        if (strpos($format, '%') === false) {
            return $format;
        }
        return strtr($format, [
            '%Y' => 'Y', '%y' => 'y', '%m' => 'm', '%d' => 'd',
            '%H' => 'H', '%M' => 'i', '%S' => 's', '%e' => 'j',
            '%B' => 'F', '%b' => 'M', '%A' => 'l', '%a' => 'D',
            '%p' => 'A', '%I' => 'h', '%T' => 'H:i:s', '%F' => 'Y-m-d',
            '%D' => 'm/d/y', '%%' => '%',
        ]);
    }
}
