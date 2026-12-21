<?php

namespace plugin\toolcms\app\service;

use function app_path;
use function base_path;
use function config;
use function is_array;
use function request;
use function runtime_path;

/**
 * 插件内置的 Blade 兼容模板引擎（无第三方依赖）。
 *
 * 为什么不用 jenssegers/blade：
 *   本项目根 vendor 的 illuminate 为 v13，而 illuminate/view 没有 v13 正式版、
 *   webman/blade 最高只支持 v12，两者无法共存在同一个 autoloader 里。
 *   因此 toolcms 自己实现一套 Blade 语法编译，编译结果写进 runtime 再 include，
 *   不引入任何 composer 依赖，插件目录不再需要 vendor。
 *
 * 支持的语法（与 Blade 行为一致）：
 *   {{ $x }}  {!! $x !!}  {{-- 注释 --}}
 *   @if @elseif @else @endif  @isset @endisset  @unless @endunless
 *   @foreach @endforeach（含 $loop：index/iteration/remaining/count/first/last/parent）
 *   @forelse @empty @endforelse
 *   @php @endphp  @json($x)
 *   @extends('layout', [...])  @section @endsection @show @yield @parent
 *   @include('view', [...])  @props([...])
 * 未识别的 @xxx 原样保留（例如 CSS 的 @media）。
 */
class BladeTemplate
{
    /**
     * 编译器版本，改动编译规则时递增以让旧缓存失效
     */
    private const VERSION = 1;

    /**
     * 与 support\view\Blade::assign 保持同样的语义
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
     * 渲染入口，签名与 Webman\View 接口一致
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
     * HTML 转义，等价于 Laravel 的 e()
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
     * 判断某个模板是否存在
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
     * 编译：把 Blade 语法翻译成 PHP
     */
    public static function compile(string $source): string
    {
        return (new BladeCompiler())->compile($source);
    }
}

/**
 * 编译后的模板运行环境（每次 render 新建实例，避免常驻进程下状态串味）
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
     * 解析模板名到具体文件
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
            // 用独立闭包执行，避免模板变量覆盖引擎自身的局部变量（如 $compiled/$path）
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

    /** @var string[] 渲染调用链，便于定位递归 */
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
        // 已有定义：若已有内容带 @parent 占位，则本次内容作为父级默认内容填进去
        if (strpos($this->sections[$name]['body'], self::PARENT_MARK) !== false) {
            $this->sections[$name]['body'] = str_replace(self::PARENT_MARK, $content, $this->sections[$name]['body']);
        }
        // 否则保留先定义（子模板）的内容，后到的当默认值忽略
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
 * 单个模板的渲染句柄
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
 * @foreach / @forelse 暴露的 $loop 变量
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
 * 语法扫描器：把模板文本翻译成 PHP 代码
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

            // 原生 PHP 区块原样输出（不解析其中的 @ 指令）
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

            // Blade 注释
            if ($ch === '{' && substr($src, $i, 4) === '{{--') {
                $end = strpos($src, '--}}', $i + 4);
                $i = $end === false ? $len : $end + 4;
                continue;
            }

            // 原样输出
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

            // Blade 里 @{{ ... }} 表示原样输出（layui 模板常这么写）
            if ($ch === '@' && substr($src, $i, 3) === '@{{') {
                $out .= '{{';
                $i += 3;
                continue;
            }

            // 指令
            if ($ch === '@' && preg_match('/^@([a-zA-Z_][a-zA-Z0-9_]*)/', substr($src, $i, 40), $m)) {
                $name = strtolower($m[1]);
                $afterName = $i + 1 + strlen($m[1]);
                // 紧跟字母数字的（例如邮箱里的 @qq）不是指令
                if ($afterName < $len && preg_match('/[a-zA-Z0-9_]/', $src[$afterName]) && !in_array($name, $this->knownDirectives(), true)) {
                    $out .= $ch;
                    $i++;
                    continue;
                }
                if (!in_array($name, $this->knownDirectives(), true)) {
                    // 未知指令（如 CSS @media）原样保留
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

                // @php ... @endphp 直接吃掉整段，不参与指令扫描
                if ($name === 'php') {
                    if ($args !== null) {
                        // 单行写法 @php($x = ...)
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
                // 正常路径已在 scan() 里整段处理，这里兜底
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
