<?php

namespace plugin\toolcms\app\service;

use function app_path;
use function base_path;
use function config;
use function is_array;
use function request;
use function runtime_path;

/**
 * Blade-compatible template engine built into the plugin (no third-party dependencies).
 *
 * Why not jenssegers/blade:
 *   The root vendor illuminate is v13, but illuminate/view has no stable v13 release and
 *   webman/blade supports at most v12; the two cannot coexist in the same autoloader.
 *   So toolcms implements its own Blade-syntax compilation, writes the result into runtime and includes it,
 *   introducing no composer dependency and removing the need for vendor in plugin directories.
 *
 * Supported syntax (matching Blade behavior):
 *   {{ $x }}  {!! $x !!}  {{-- comment --}}
 *   @if @elseif @else @endif  @isset @endisset  @unless @endunless
 *   @foreach @endforeach (including $loop: index/iteration/remaining/count/first/last/parent)
 *   @forelse @empty @endforelse
 *   @php @endphp  @json($x)
 *   @extends('layout', [...])  @section @endsection @show @yield @parent
 *   @include('view', [...])  @props([...])
 * Unrecognized @xxx is kept as-is (e.g. CSS @media).
 */
class BladeTemplate
{
    /**
     * Compiler version; increment when compilation rules change to invalidate old caches.
     */
    private const VERSION = 1;

    /**
     * Keeps the same semantics as support\view\Blade::assign.
     * @param string|array $name
     * @param mixed $value
     */
    public static function assign(string|array $name, mixed $value = null): void
    {
        $request = request();
        if (!$request) {
            return;
        }
        $request->_view_vars = array_merge((array)$request->_view_vars, is_array($name) ? $name : [$name => $value]);
    }

    /**
     * Render entry point; signature matches the Webman\View interface.
     */
    public static function render(string $template, array $vars, ?string $app = null, ?string $plugin = null): string
    {
        $request = request();
        $plugin = $plugin === null ? ($request->plugin ?? '') : $plugin;
        $app = $app === null ? ($request->app ?? '') : $app;
        $baseViewPath = $plugin ? base_path() . "/plugin/$plugin/app" : app_path();
        if ($template !== '' && $template[0] === '/') {
            if (strpos($template, '/view/') !== false) {
                [$viewPath, $template] = explode('/view/', $template, 2);
                $viewPath = base_path("$viewPath/view");
            } else {
                $viewPath = base_path();
                $template = ltrim($template, '/');
            }
        } else {
            $viewPath = $app === '' ? "$baseViewPath/view" : "$baseViewPath/$app/view";
        }
        if (isset($request->_view_vars)) {
            $vars = array_merge((array)$request->_view_vars, $vars);
        }
        $env = new BladeEnv($viewPath);
        return $env->make($template, $vars)->render();
    }

    /**
     * HTML escaping, equivalent to Laravel's e().
     */
    public static function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        if (is_object($value) && !method_exists($value, '__toString')) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }

    public static function cachePath(): string
    {
        $path = runtime_path() . '/views/toolcms-blade';
        if (!is_dir($path)) {
            mkdir($path, 0777, true);
        }
        return $path;
    }

    /**
     * Check whether a template exists.
     */
    public static function exists(string $template, ?string $plugin = null, ?string $app = null): bool
    {
        $env = new BladeEnv(self::resolveViewPath($template, $app, $plugin));
        return is_file($env->resolveFile($template));
    }

    private static function resolveViewPath(string $template, ?string $app, ?string $plugin): string
    {
        $request = request();
        $plugin = $plugin === null ? ($request->plugin ?? '') : $plugin;
        $app = $app === null ? ($request->app ?? '') : $app;
        $baseViewPath = $plugin ? base_path() . "/plugin/$plugin/app" : app_path();
        if ($template !== '' && $template[0] === '/') {
            if (strpos($template, '/view/') !== false) {
                [$viewPath] = explode('/view/', $template, 2);
                return base_path("$viewPath/view");
            }
            return base_path();
        }
        return $app === '' ? "$baseViewPath/view" : "$baseViewPath/$app/view";
    }

    /**
     * Compile: translate Blade syntax into PHP.
     */
    public static function compile(string $source): string
    {
        return (new BladeCompiler())->compile($source);
    }
}

/**
 * Runtime environment for a compiled template (a new instance is created per render to avoid state leakage in the resident process).
 */
class BladeEnv
{
    /** @var array<string, array{body:string, seen:bool}> */
    private array $sections = [];

    /** @var string[] */
    private array $sectionStack = [];

    private ?string $lastStoppedSection = null;

    /** @var array{0:string,1:array}|null */
    private ?array $parent = null;

    private string $viewPath;

    public const PARENT_MARK = "\x02BLADE_PARENT\x02";

    public function __construct(string $viewPath)
    {
        $this->viewPath = rtrim($viewPath, '/\\');
    }

    /**
     * Resolve a template name to a concrete file.
     */
    public function resolveFile(string $name): string
    {
        $name = str_replace('.', '/', $name);
        if ($name !== '' && $name[0] === '/') {
            return base_path(ltrim($name, '/')) . '.blade.php';
        }
        return $this->viewPath . '/' . $name . '.blade.php';
    }

    public function make(string $name, array $data = []): BladeView
    {
        return new BladeView($this, $this->resolveFile($name), $data);
    }

    public function renderFile(string $file, array $data): string
    {
        if (++$this->depth > 32) {
            $this->depth--;
            $chain = array_slice($this->chain, -6);
            throw new \RuntimeException('TOOLCMS 模板递归过深（超过 32 层）: ' . basename($file) . ' | 调用链: ' . implode(' -> ', array_map('basename', $chain)));
        }
        $this->chain[] = $file;
        $__engine = $this;
        $__path = $this->compileFile($file);
        $__vars = $data;
        unset($__vars['__env'], $__vars['__data'], $__vars['__path'], $__vars['__vars'], $__vars['__engine']);
        ob_start();
        try {
            // Execute in a separate closure so template variables cannot overwrite the engine's own local variables (such as $compiled/$path).
            (function () use ($__path, $__vars, $__engine) {
                $__env = $__engine;
                $__data = $__vars;
                extract($__vars, EXTR_SKIP);
                include $__path;
            })();
        } finally {
            $content = ob_get_clean();
            $this->depth--;
            array_pop($this->chain);
        }
        return (string)$content;
    }

    private int $depth = 0;

    /** @var string[] Render call chain, useful for locating recursion. */
    private array $chain = [];

    private function compileFile(string $file): string
    {
        if (!is_file($file)) {
            throw new \RuntimeException("TOOLCMS 模板不存在: $file");
        }
        $mtime = filemtime($file);
        $compiled = BladeTemplate::cachePath() . '/' . sha1($file) . '-' . $mtime . '.php';
        if (!is_file($compiled)) {
            $source = file_get_contents($file);
            $code = BladeTemplate::compile($source);
            file_put_contents($compiled, $code, LOCK_EX);
        }
        return $compiled;
    }

    public function setParent(string $name, array $data, array $vars): void
    {
        $this->parent = [$name, array_merge($vars, $data)];
    }

    public function renderParent(): string
    {
        if (!$this->parent) {
            return '';
        }
        [$name, $vars] = $this->parent;
        $this->parent = null;
        return $this->make($name, $this->cleanVars($vars))->render();
    }

    public function includeView(string $name, array $data, array $vars): string
    {
        return $this->make($name, array_merge($this->cleanVars($vars), $data))->render();
    }

    private function cleanVars(array $vars): array
    {
        unset(
            $vars['__env'], $vars['__data'], $vars['__path'], $vars['__vars'], $vars['__engine'],
            $vars['file'], $vars['name'], $vars['data'], $vars['content'], $vars['compiled']
        );
        return $vars;
    }

    public function startSection(string $name): void
    {
        $this->sectionStack[] = $name;
        ob_start();
    }

    public function stopSection(): void
    {
        $content = ob_get_clean();
        $name = array_pop($this->sectionStack);
        $this->lastStoppedSection = $name;
        if ($name === null) {
            return;
        }
        if (!isset($this->sections[$name])) {
            $this->sections[$name] = ['body' => $content, 'seen' => true];
            return;
        }
        // Existing definition: if the current content already has an @parent placeholder, this content is filled in as the parent's default content.
        if (strpos($this->sections[$name]['body'], self::PARENT_MARK) !== false) {
            $this->sections[$name]['body'] = str_replace(self::PARENT_MARK, $content, $this->sections[$name]['body']);
        }
        // Otherwise keep the content defined first (the child template); the later one is treated as a default and ignored.
    }

    public function yieldSection(): string
    {
        return $this->yieldContent($this->lastStoppedSection ?? '', null);
    }

    public function yieldContent(string $name, mixed $default = null): string
    {
        if (isset($this->sections[$name])) {
            return str_replace(self::PARENT_MARK, '', $this->sections[$name]['body']);
        }
        if ($default === null) {
            return '';
        }
        return (string)$default;
    }

    public function hasSection(string $name): bool
    {
        return isset($this->sections[$name]);
    }
}

/**
 * Render handle for a single template.
 */
class BladeView
{
    public function __construct(private BladeEnv $env, private string $file, private array $data)
    {
    }

    public function render(): string
    {
        return $this->env->renderFile($this->file, $this->data);
    }

    public function __toString(): string
    {
        return $this->render();
    }
}

/**
 * The $loop variable exposed by @foreach / @forelse.
 */
class LoopVar
{
    public int $index;
    public int $iteration;
    public int $remaining;
    public int $count;
    public bool $first;
    public bool $last;
    public int $depth;
    public ?LoopVar $parent;

    public function __construct(int $index, int $count, ?LoopVar $parent = null)
    {
        $this->index = $index;
        $this->iteration = $index;
        $this->count = $count;
        $this->remaining = max(0, $count - $index);
        $this->first = $index === 1;
        $this->last = $index === $count;
        $this->parent = $parent;
        $this->depth = $parent ? $parent->depth + 1 : 1;
    }
}

/**
 * Syntax scanner: translates template text into PHP code.
 */
class BladeCompiler
{
    private int $loopCounter = 0;

    /** @var int[] */
    private array $loopStack = [];

    /** @var int[] */
    private array $forelseStack = [];

    private ?string $parentDirective = null;

    public function compile(string $src): string
    {
        $code = $this->scan($src);
        if ($this->parentDirective !== null) {
            $code .= "\n<?php echo \$__env->renderParent(); ?>";
        }
        return $code;
    }

    private function scan(string $src): string
    {
        $out = '';
        $len = strlen($src);
        $i = 0;
        while ($i < $len) {
            $ch = $src[$i];

            // Native PHP blocks are output verbatim (the @ directives inside are not parsed).
            if ($ch === '<' && substr($src, $i, 2) === '<?') {
                $end = strpos($src, '?>', $i);
                if ($end === false) {
                    $out .= substr($src, $i);
                    break;
                }
                $out .= substr($src, $i, $end - $i + 2);
                $i = $end + 2;
                continue;
            }

            // Blade comments
            if ($ch === '{' && substr($src, $i, 4) === '{{--') {
                $end = strpos($src, '--}}', $i + 4);
                $i = $end === false ? $len : $end + 4;
                continue;
            }

            // Output as-is.
            if ($ch === '{' && substr($src, $i, 3) === '{!!') {
                [$expr, $i] = $this->readUntil($src, $i + 3, '!!}');
                $out .= '<?php echo ' . trim($expr) . '; ?>';
                continue;
            }
            if ($ch === '{' && substr($src, $i, 3) === '{{{') {
                [$expr, $i] = $this->readUntil($src, $i + 3, '}}}');
                $out .= '<?php echo \\plugin\\toolcms\\app\\service\\BladeTemplate::e(' . trim($expr) . '); ?>';
                continue;
            }
            if ($ch === '{' && substr($src, $i, 2) === '{{') {
                [$expr, $i] = $this->readUntil($src, $i + 2, '}}');
                $out .= '<?php echo \\plugin\\toolcms\\app\\service\\BladeTemplate::e(' . trim($expr) . '); ?>';
                continue;
            }

            // In Blade, @{{ ... }} means output as-is (commonly used in layui templates).
            if ($ch === '@' && substr($src, $i, 3) === '@{{') {
                $out .= '{{';
                $i += 3;
                continue;
            }

            // Directive
            if ($ch === '@' && preg_match('/^@([a-zA-Z_][a-zA-Z0-9_]*)/', substr($src, $i, 40), $m)) {
                $name = strtolower($m[1]);
                $afterName = $i + 1 + strlen($m[1]);
                // Something immediately following alphanumeric characters (e.g. @qq in an email) is not a directive.
                if ($afterName < $len && preg_match('/[a-zA-Z0-9_]/', $src[$afterName]) && !in_array($name, $this->knownDirectives(), true)) {
                    $out .= $ch;
                    $i++;
                    continue;
                }
                if (!in_array($name, $this->knownDirectives(), true)) {
                    // Unknown directives (e.g. CSS @media) are kept as-is.
                    $out .= substr($src, $i, 1 + strlen($m[1]));
                    $i = $afterName;
                    continue;
                }
                $args = null;
                $next = $afterName;
                while ($next < $len && ($src[$next] === ' ' || $src[$next] === "\t")) {
                    $next++;
                }
                if ($next < $len && $src[$next] === '(') {
                    [$inner, $next] = $this->readParens($src, $next);
                    $args = $inner;
                }
                $i = $next;

                // @php ... @endphp consumes the whole segment directly and does not participate in directive scanning.
                if ($name === 'php') {
                    if ($args !== null) {
                        // Single-line form @php($x = ...)
                        $out .= '<?php ' . $args . '; ?>';
                        continue;
                    }
                    $end = strpos($src, '@endphp', $i);
                    if ($end === false) {
                        $out .= '<?php ' . substr($src, $i) . ' ?>';
                        $i = $len;
                    } else {
                        $out .= '<?php ' . substr($src, $i, $end - $i) . ' ?>';
                        $i = $end + strlen('@endphp');
                    }
                    continue;
                }

                $out .= $this->directive($name, $args, $src);
                continue;
            }

            $out .= $ch;
            $i++;
        }
        return $out;
    }

    private function knownDirectives(): array
    {
        return [
            'if', 'elseif', 'else', 'endif', 'unless', 'endunless',
            'isset', 'endisset', 'empty', 'endempty',
            'foreach', 'endforeach', 'forelse', 'endforelse',
            'php', 'endphp', 'json', 'props',
            'extends', 'section', 'endsection', 'show', 'yield', 'parent',
            'include',
        ];
    }

    private function directive(string $name, ?string $args, string $src): string
    {
        $args = $args === null ? '' : trim($args);
        switch ($name) {
            case 'if':
                return "<?php if ($args): ?>";
            case 'elseif':
                return "<?php elseif ($args): ?>";
            case 'else':
                return '<?php else: ?>';
            case 'endif':
                return '<?php endif; ?>';
            case 'unless':
                return "<?php if (!($args)): ?>";
            case 'endunless':
                return '<?php endif; ?>';
            case 'isset':
                return "<?php if (isset($args)): ?>";
            case 'endisset':
                return '<?php endif; ?>';
            case 'empty':
                if ($this->forelseStack) {
                    return '<?php endforeach; else: ?>';
                }
                return "<?php if (empty($args)): ?>";
            case 'endempty':
                return '<?php endif; ?>';
            case 'foreach':
                return $this->compileForeach($args, false);
            case 'forelse':
                return $this->compileForeach($args, true);
            case 'endforeach':
                $id = array_pop($this->loopStack);
                return "<?php endforeach; \$loop = \$__loopParent$id; ?>";
            case 'endforelse':
                $id = array_pop($this->loopStack);
                $this->forelseStack = array_values(array_diff($this->forelseStack, [$id]));
                return "<?php endif; \$loop = \$__loopParent$id; ?>";
            case 'php':
                // The normal path is already handled as a whole in scan(); this is only a fallback.
                return '';
            case 'json':
                return '<?php echo json_encode(' . $args . ', 15); ?>';
            case 'props':
                return '<?php foreach ((array)(' . $args . ') as $__pk => $__pv) { if (!isset($$__pk)) { $$__pk = $__pv; } } ?>';
            case 'extends':
                $parts = $this->splitArgs($args);
                $view = $parts[0] ?? "''";
                $data = $parts[1] ?? '[]';
                $this->parentDirective = '1';
                return "<?php \$__env->setParent($view, (array)$data, get_defined_vars()); ?>";
            case 'section':
                $parts = $this->splitArgs($args);
                $view = $parts[0] ?? "''";
                if (isset($parts[1])) {
                    return "<?php \$__env->startSection($view); echo " . $parts[1] . '; $__env->stopSection(); ?>';
                }
                return "<?php \$__env->startSection($view); ?>";
            case 'endsection':
                return '<?php $__env->stopSection(); ?>';
            case 'show':
                return '<?php $__env->stopSection(); echo $__env->yieldSection(); ?>';
            case 'yield':
                $parts = $this->splitArgs($args);
                $view = $parts[0] ?? "''";
                $default = $parts[1] ?? 'null';
                return "<?php echo \$__env->yieldContent($view, $default); ?>";
            case 'parent':
                return '<?php echo \\plugin\\toolcms\\app\\service\\BladeEnv::PARENT_MARK; ?>';
            case 'include':
                $parts = $this->splitArgs($args);
                $view = $parts[0] ?? "''";
                $data = $parts[1] ?? '[]';
                return "<?php echo \$__env->includeView($view, (array)$data, get_defined_vars()); ?>";
        }
        return '';
    }

    private function compileForeach(string $args, bool $forelse): string
    {
        $this->loopCounter++;
        $id = $this->loopCounter;
        $this->loopStack[] = $id;
        $pos = $this->findTopLevelAs($args);
        if ($pos === null) {
            return '<?php /* @foreach 缺少 as 关键字 */ ?>';
        }
        $collection = trim(substr($args, 0, $pos));
        $iteration = trim(substr($args, $pos + 4));
        $setup = "<?php \$__loopData$id = $collection; \$__loopTotal$id = is_countable(\$__loopData$id) ? count(\$__loopData$id) : 0;"
            . " \$__loopIndex$id = 0; \$__loopParent$id = \$loop ?? null;";
        if ($forelse) {
            $this->forelseStack[] = $id;
            return $setup . " if (\$__loopTotal$id > 0): foreach (\$__loopData$id as $iteration): \$__loopIndex$id++;"
                . " \$loop = new \\plugin\\toolcms\\app\\service\\LoopVar(\$__loopIndex$id, \$__loopTotal$id, \$__loopParent$id); ?>";
        }
        return $setup . " foreach (\$__loopData$id as $iteration): \$__loopIndex$id++;"
            . " \$loop = new \\plugin\\toolcms\\app\\service\\LoopVar(\$__loopIndex$id, \$__loopTotal$id, \$__loopParent$id); ?>";
    }

    private function readUntil(string $src, int $start, string $terminator): array
    {
        $len = strlen($src);
        $i = $start;
        $quote = null;
        while ($i < $len) {
            $c = $src[$i];
            if ($quote !== null) {
                if ($c === '\\') {
                    $i += 2;
                    continue;
                }
                if ($c === $quote) {
                    $quote = null;
                }
                $i++;
                continue;
            }
            if ($c === "'" || $c === '"') {
                $quote = $c;
                $i++;
                continue;
            }
            if (substr($src, $i, strlen($terminator)) === $terminator) {
                return [substr($src, $start, $i - $start), $i + strlen($terminator)];
            }
            $i++;
        }
        return [substr($src, $start), $len];
    }

    private function readParens(string $src, int $start): array
    {
        $len = strlen($src);
        $depth = 0;
        $quote = null;
        $i = $start;
        while ($i < $len) {
            $c = $src[$i];
            if ($quote !== null) {
                if ($c === '\\') {
                    $i += 2;
                    continue;
                }
                if ($c === $quote) {
                    $quote = null;
                }
                $i++;
                continue;
            }
            if ($c === "'" || $c === '"') {
                $quote = $c;
                $i++;
                continue;
            }
            if ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                $depth--;
                if ($depth === 0) {
                    return [substr($src, $start + 1, $i - $start - 1), $i + 1];
                }
            }
            $i++;
        }
        return [substr($src, $start + 1), $len];
    }

    private function splitArgs(string $args): array
    {
        $parts = [];
        $depth = 0;
        $quote = null;
        $current = '';
        $len = strlen($args);
        for ($i = 0; $i < $len; $i++) {
            $c = $args[$i];
            if ($quote !== null) {
                $current .= $c;
                if ($c === '\\' && $i + 1 < $len) {
                    $current .= $args[++$i];
                    continue;
                }
                if ($c === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($c === "'" || $c === '"') {
                $quote = $c;
                $current .= $c;
                continue;
            }
            if ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
                $current .= $c;
                continue;
            }
            if ($c === ')' || $c === ']' || $c === '}') {
                $depth--;
                $current .= $c;
                continue;
            }
            if ($c === ',' && $depth === 0) {
                $parts[] = trim($current);
                $current = '';
                continue;
            }
            $current .= $c;
        }
        if ($current !== '' || $parts) {
            $parts[] = trim($current);
        }
        return $parts;
    }

    private function findTopLevelAs(string $args): ?int
    {
        $depth = 0;
        $quote = null;
        $len = strlen($args);
        for ($i = 0; $i < $len - 3; $i++) {
            $c = $args[$i];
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
            if ($c === "'" || $c === '"') {
                $quote = $c;
                continue;
            }
            if ($c === '(' || $c === '[') {
                $depth++;
                continue;
            }
            if ($c === ')' || $c === ']') {
                $depth--;
                continue;
            }
            if ($depth === 0 && substr($args, $i, 4) === ' as ') {
                return $i;
            }
        }
        return null;
    }
}
