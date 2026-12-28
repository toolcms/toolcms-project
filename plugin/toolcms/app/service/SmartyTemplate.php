<?php

namespace plugin\toolcms\app\service;

/**
 * Smarty 语法模板引擎（编译型，插件内实现）
 *
 * 只做语法翻译：把模板文本编译成 PHP 写进 runtime/toolcms/template，再 include。
 * 语法走 Smarty 花括号标签，变量由 toolcms 控制器提供，不引入 smarty/smarty 依赖。
 *
 * 已支持：
 *   {$article.title} / {$article->title} / {$arr[$key]} / {$arr['key']}
 *   {$smarty.now} / {$smarty.get.x} / {$smarty.post.x} / {$smarty.session.x}
 *   {$smarty.const.NAME} / {$smarty.template} / {$smarty.capture.name}
 *   {$item@index} / {$item@iteration} / {$item@first} / {$item@last} / {$item@key} / {$item@total}
 *   {if 条件} {elseif} {else} {/if}
 *   {foreach $arr as $item} {foreachelse} {/foreach}
 *   {foreach $arr as $k => $v name="list"} {/foreach}
 *   {section name="i" loop=$arr} {sectionelse} {/section}
 *   {for $i=1 to 10 step 2} {/for} / {for start="1" end="10" name="i"} {/for}
 *   {switch $x} {case 'a'} ... {/case} {default} ... {/default} {/switch}
 *   {while 条件} {/while}
 *   {break} / {continue}
 *   {literal} ... {/literal}
 *   {strip} ... {/strip}
 *   {capture name="x"} ... {/capture}
 *   {assign var="x" value=表达式} / {assign "x" $value}
 *   {append var="list" value=$item index="k"}
 *   {include file="nav" assign="x" foo="bar"}
 *   {function name="menu" level=0} ... {/function} / {call name="menu" level=2}
 *   {cycle values="a,b" name="x"} / {counter name="x" start=1}
 *   {math equation="x + y*2" x=1 y=2 format="%d"}
 *   {html_options options=$list selected=$id name="cat"}
 *   {html_checkboxes name="tags" options=$tags selected=$sel}
 *   {html_radios name="status" options=$status selected=$cur}
 *   {ldelim} / {rdelim}
 *   {* 注释 *}
 *   过滤器：escape/default/count/nl2br/truncate/upper/lower/strip_tags/date_format/
 *           number_format/replace/regex_replace/cat/indent/capitalize/count_words/
 *           count_characters/wordwrap/spacify/unescape/urlencode/json_encode 等
 *   自有函数：{text($content,120)}、{esc(...)}、{raw(...)}、{asset('css/x.css')}
 *   原生函数：{date('Y-m-d', $article.created_at)} 及白名单函数；{:func(...)} 简写
 *   TOOLCMS 扩展：{switch}、{php}、{:func(...)} 及 {text}/{esc}/{raw}/{asset}/{date} 等函数标签
 *   PHP 代码块：{php} ... {/php} 会原样编译成 <?php ... ?>
 *
 * 模板文件放在 themes/{主题}/ 下，扩展名 .php，可直接平铺（list.php、detail.php），
 * 也可以用 index/list.php 这种目录结构；平铺时传 index/list 也会自动回退到根目录同名文件。
 * 编辑模板文件后按 mtime 自动重编译，不需要重启 webman、也不需要清缓存。
 *
 * 未实现：{block}/{extends} 模板继承、{eval}、{textformat}、{html_select_date}。
 *        需要复杂逻辑时也可以用原生 <?php ?> 或 {php}...{/php}。
 */
class SmartyTemplate
{
    /**
     * 编译器版本，改动编译规则时递增，让旧缓存自然失效
     */
    private const VERSION = 12;

    /**
     * 模板里可直接调用的原生函数（其余函数名保持原样，不会被编译）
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
     * 由本类实现的自有函数
     */
    private const OWN_FUNCS = ['text', 'esc', 'raw', 'asset'];

    /**
     * 全限定类名，编译产物里用，避免模板文件没有 namespace 上下文
     */
    private const CLS = '\plugin\toolcms\app\service\SmartyTemplate';

    private string $theme;

    private string $themeDir;

    private string $cacheDir;

    /**
     * 每次解析重置，保证嵌套循环/区块的变量名不冲突
     */
    private int $blockSeq = 0;

    /**
     * {cycle} 的运行期状态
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
     * 渲染入口
     * @param string $theme 主题名
     * @param string $path 模板相对路径（不带 .php），如 index/list
     * @param array $data 模板变量
     * @return string
     */
    public static function render(string $theme, string $path, array $data = []): string
    {
        return (new self($theme))->output($path, $data);
    }

    /**
     * 渲染一个模板文件；主题有 layout.php 时自动套骨架（片段的输出作为 $content 传进去）
     */
    public function output(string $path, array $data = []): string
    {
        $rel = ltrim(str_replace('\\', '/', $path), '/');
        if (substr($rel, -4) !== '.php') {
            $rel .= '.php';
        }
        $file = $this->themeDir . '/' . $rel;
        // 平铺主题：控制器仍按 index/list 取模板，主题根目录有 list.php 就直接用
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

        // 当前请求元信息统一挂在 $site.meta，并平铺 $site.template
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
     * 供 {include file="xxx"} 引入子模板
     * @param string $name 子模板名（可带目录，不带 .php）
     * @param array $vars 上层模板的全部变量
     * @param string $from 上层模板所在相对目录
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
     * 执行编译后的模板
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
     * 模板默认变量：模板可以放心引用这些名字，控制器没传也不会报警告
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
     * 找子模板相对路径：优先当前目录，其次主题根目录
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
            // {include file="components/comment"} 这类写法，目录不存在时回退到根目录同名文件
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
     * 编译模板文件，返回编译后的 PHP 文件路径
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
     * 语法翻译：逐字符扫描，支持嵌套块、literal、PHP 代码块，避免正则误伤字符串里的花括号
     * @param string $src 模板原文
     * @param string $fromDir 当前模板相对目录（子模板查找用）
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

            // 模板里允许写原生 PHP，整段跳过，避免把 PHP 花括号当标签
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

            // 注释 {* ... *}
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

            // {php} ... {/php} 原样编译成 PHP 代码块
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

            // {literal} 原样输出到 {/literal}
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
     * 从 { 开始读取一个标签，字符串里的 } 不结束标签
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
     * 编译单个标签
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

        // {:func(...)} 输出函数简写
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
                // 编译型模板没有缓存区块，占位兼容旧模板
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
                // parse() 已经处理 literal 块，这里只兜底
                return $raw;
        }

        // {func(...)} 函数标签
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
     * 关闭标签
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
            // 兼容 {foreach $arr as $k => $v name="list"}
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
     * {for $i=1 to 10 step 2} 或 {for start="1" end="10" name="i"}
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

        // 除 file / assign / 缓存参数外的属性，会作为变量传进被包含模板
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
     * 输出标签 {$expr|filter}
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
     * 函数标签，返回 PHP 表达式；未知函数返回 null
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
     * 函数/过滤器参数列表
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
     * 表达式翻译：变量、字符串和 Smarty 单词运算符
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

            // Smarty 判断后缀：is even / is odd / is [not] div by N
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

            // Smarty 单词运算符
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
     * 变量路径翻译
     * @param string $code 完整表达式
     * @param int $i 当前位置（$ 的下标）
     * @param array $stack 当前块上下文
     * @return string
     */
    private function compileVariable(string $code, int &$i, array $stack): string
    {
        $i++; // 跳过 $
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
     * 循环属性：$item@index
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
     * 循环属性代码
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
     * 命名 foreach 属性：{$smarty.foreach.list.index}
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
     * 命名 section 属性：{$smarty.section.i.index}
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
     * 读取 [] 内的 key，i 指向 [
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
     * 数组下标翻译；section 名称直接映射到 section 的 index 变量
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
     * 变量名归一化：item / $item
     */
    private function normalizeVarName(string $name): string
    {
        $name = trim($name);
        $name = ltrim($name, '$');
        $name = trim($name, '\'"');
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) ? $name : 'item';
    }

    /**
     * 属性值：带引号按字符串，否则按表达式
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
     * 属性列表：key="value" key='value' key=value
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
     * 按顶层分隔符切分，过滤字符串/括号里的分隔符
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
     * 拆分输出表达式和过滤器链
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
                // 不把 || 当作过滤器分隔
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
     * 表达式 + 过滤器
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
     * 过滤器翻译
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
                // 未实现的过滤器保持原值，不报错
                return $expr;
        }
    }

    /**
     * 过滤器参数：字符串保留，变量/数字走表达式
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
     * 去掉引号取字面量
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
     * 第一个顶层冒号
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
     * 当前栈顶类型
     */
    private function topIs(array $stack, string $type): bool
    {
        return $this->top($stack) !== null && $this->top($stack)['type'] === $type;
    }

    /**
     * 栈顶
     */
    private function top(array $stack): ?array
    {
        return $stack === [] ? null : $stack[count($stack) - 1];
    }

    /**
     * 模板里 {$arr|count} 用，兼容数组、Countable 和字符串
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
     * 纯文本按字符截断（{$content|truncate:120}），不做标签处理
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
     * 逐级取值：数组、对象属性、无参方法、Eloquent 属性与关系都支持，取不到给 null
     * @param mixed $target
     * @param string $path 点号路径，如 title / category.name / link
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
     * 动态下标：数组、ArrayAccess、对象属性都支持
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
     * 取一层
     * @param mixed $target
     * @param string $seg
     * @return mixed
     */
    private static function segment($target, string $seg)
    {
        if (is_array($target)) {
            return $target[$seg] ?? null;
        }
        // Eloquent 模型：属性 → 已加载关系 → 无参方法。不能直接用 offsetExists，
        // 否则 getAttribute 会把 link() 这类普通方法当成关系方法并抛 LogicException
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
     * 调用无参公共方法；关系方法取关系结果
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
     * 日期格式化，兼容 Carbon / 时间戳 / 日期字符串；{date('Y-m-d', $article.created_at)}
     * @param string $format
     * @param mixed $value 传空取当前时间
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
     * 转义输出
     * @param mixed $value
     * @return string
     */
    public static function esc($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * 去除标签后截断输出（标题、摘要、评论内容用这个）
     * @param mixed $html
     * @param int $len 0 表示不截断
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
     * 原样输出（正文 HTML）
     * @param mixed $value
     * @return string
     */
    public static function raw($value): string
    {
        return (string) $value;
    }

    /**
     * 插件静态资源 URL，如 {asset('css/smarty-default.css')}
     */
    public static function asset(string $path): string
    {
        return '/app/toolcms/' . ltrim(str_replace('\\', '/', $path), '/');
    }

    /**
     * {math} 计算简单算式，变量已由模板编译成数值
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
     * 安全算术表达式求值（{math} 专用）：仅允许数字、+ - * / %、括号、一元正负号与小数；
     * 遇非法字符、括号不闭合、除零等返回 null。用纯解析替代 eval，避免动态代码执行告警。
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
     * {html_options}：输出 option 列表；带 name 时自动包 select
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
     * options / values+output 统一成 value => label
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
     * 宽松布尔值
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
     * 缩进多行文本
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
     * 单词数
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
     * 字符间插空格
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
     * Smarty strftime 风格格式转 PHP date 格式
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
