<?php

namespace plugin\toolcms\app\admin\controller;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use plugin\toolcms\app\admin\service\EmptyDirectoryCleaner;
use plugin\toolcms\app\model\Article;
use plugin\toolcms\app\model\Category;
use support\Request;
use support\Response;
use Throwable;

/**
 * TOOLCMS 附件管理
 *
 * 只管理 TOOLCMS 自己的上传目录 plugin/toolcms/public/upload，
 * 与 admin 插件的附件表、上传目录完全分开。
 */
class AttachmentController
{
    /**
     * 禁止出现在附件列表中的脚本/可执行扩展名
     */
    protected const FORBIDDEN_EXT = [
        'php', 'php3', 'php4', 'php5', 'phtml', 'phar',
        'asp', 'aspx', 'jsp', 'jspx', 'cgi', 'pl',
        'exe', 'bat', 'cmd', 'com', 'sh', 'bash', 'ps1', 'vbs',
        'js', 'mjs', 'css', 'html', 'htm', 'shtml',
        'ini', 'htaccess', 'htpasswd',
    ];

    /**
     * 页面
     */
    public function index(Request $request): Response
    {
        return view('attachment/index', [
            'articleCategories' => $this->articleCategories(),
        ]);
    }

    /**
     * 附件列表（直接扫描 TOOLCMS 上传目录）
     */
    public function files(Request $request): Response
    {
        $root = $this->root();
        if (!is_dir($root)) {
            return json(['code' => 0, 'msg' => 'success', 'count' => 0, 'data' => []]);
        }

        $keyword = mb_strtolower(trim((string)$request->get('keyword', '')));
        $extFilter = array_values(array_filter(array_map('trim', explode(',', mb_strtolower((string)$request->get('ext', ''))))));
        $dirFilter = trim(str_replace('\\', '/', (string)$request->get('dir', '')), '/');
        $articleCategory = max(0, (int)$request->get('article_category', 0));
        $articlePaths = [];
        if ($articleCategory > 0) {
            try {
                $articlePaths = $this->articleAttachmentPaths($articleCategory);
            } catch (Throwable $e) {
                return json(['code' => 1, 'msg' => '读取栏目分类附件失败：' . $e->getMessage(), 'count' => 0, 'data' => []]);
            }
        }

        $items = [];
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->isLink()) {
                    continue;
                }
                $path = str_replace('\\', '/', $file->getPathname());
                $rel = ltrim(str_replace('\\', '/', substr($path, strlen($root))), '/');
                if (!$this->isAllowed($rel)) {
                    continue;
                }
                if ($keyword !== '' && mb_stripos(mb_strtolower($rel), $keyword) === false) {
                    continue;
                }
                $ext = strtolower((string)pathinfo($rel, PATHINFO_EXTENSION));
                if ($extFilter && !in_array($ext, $extFilter, true)) {
                    continue;
                }
                if ($dirFilter !== '' && !str_starts_with($rel, $dirFilter . '/')) {
                    continue;
                }
                if ($articleCategory > 0 && !isset($articlePaths[$rel])) {
                    continue;
                }
                $items[] = [
                    'rel' => $rel,
                    'mtime' => (int)$file->getMTime(),
                    'size' => (int)$file->getSize(),
                ];
            }
        } catch (Throwable $e) {
            return json(['code' => 1, 'msg' => '读取附件目录失败：' . $e->getMessage(), 'count' => 0, 'data' => []]);
        }

        usort($items, static function (array $a, array $b): int {
            return $b['mtime'] <=> $a['mtime'] ?: strcmp($a['rel'], $b['rel']);
        });

        $total = count($items);
        $page = max(1, (int)$request->get('page', 1));
        $limit = (int)$request->get('limit', 20);
        $limit = max(1, min(200, $limit));
        $offset = ($page - 1) * $limit;
        $rows = [];
        foreach (array_slice($items, $offset, $limit) as $item) {
            $rel = $item['rel'];
            $path = $root . '/' . $rel;
            $ext = strtolower((string)pathinfo($rel, PATHINFO_EXTENSION));
            $width = $height = 0;
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'avif'], true)) {
                $info = @getimagesize($path);
                if ($info) {
                    $width = (int)$info[0];
                    $height = (int)$info[1];
                }
            }
            $rows[] = [
                'id' => $rel,
                'name' => basename($rel),
                'dir' => dirname($rel) === '.' ? '' : dirname($rel),
                'url' => $this->url($rel),
                'file_size' => $item['size'],
                'ext' => $ext,
                'mime_type' => (string)@mime_content_type($path),
                'image_width' => $width,
                'image_height' => $height,
                'created_at' => date('Y-m-d H:i:s', $item['mtime']),
            ];
        }

        return json([
            'code' => 0,
            'msg' => 'success',
            'count' => $total,
            'data' => $rows,
        ]);
    }

    /**
     * 删除附件（只允许删除 TOOLCMS 上传目录内的普通文件）
     */
    public function delete(Request $request): Response
    {
        $ids = $request->post('ids', []);
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        if (!$ids) {
            return json(['code' => 1, 'msg' => '未选择附件']);
        }

        $root = $this->root();
        $rootReal = realpath($root);
        if ($rootReal === false) {
            return json(['code' => 1, 'msg' => 'TOOLCMS 上传目录不存在']);
        }

        $deleted = 0;
        $failed = [];
        foreach ($ids as $id) {
            $rel = ltrim(str_replace('\\', '/', (string)$id), '/');
            if (!$this->isAllowed($rel) || str_contains($rel, '..') || str_contains($rel, "\0")) {
                $failed[] = (string)$id;
                continue;
            }
            $full = realpath($rootReal . '/' . $rel);
            if ($full === false || !is_file($full) || is_link($full)) {
                $failed[] = (string)$id;
                continue;
            }
            if (!str_starts_with(str_replace('\\', '/', $full), str_replace('\\', '/', $rootReal) . '/')) {
                $failed[] = (string)$id;
                continue;
            }
            if (!@unlink($full)) {
                $failed[] = (string)$id;
                continue;
            }
            $deleted++;
        }

        if ($deleted > 0) {
            try {
                EmptyDirectoryCleaner::clean(base_path('plugin/toolcms/public'));
            } catch (Throwable $e) {
                // 清理空目录失败不影响附件删除结果
            }
        }

        if ($deleted === 0) {
            return json(['code' => 1, 'msg' => '删除失败，文件可能不存在或路径不合法']);
        }
        return json([
            'code' => 0,
            'msg' => $failed ? "已删除 {$deleted} 个，失败 " . count($failed) . ' 个' : "已删除 {$deleted} 个附件",
            'data' => ['deleted' => $deleted, 'failed' => $failed],
        ]);
    }

    /**
     * 上传附件到 TOOLCMS 上传目录
     */
    public function upload(Request $request): Response
    {
        $file = current($request->file());
        if (!$file || !$file->isValid()) {
            return json(['code' => 1, 'msg' => '未找到上传文件']);
        }

        $originalName = (string)$file->getUploadName();
        $size = (int)$file->getSize();
        $ext = strtolower((string)$file->getUploadExtension());
        if ($ext === '') {
            $ext = strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION));
        }
        if (in_array($ext, self::FORBIDDEN_EXT, true)) {
            return json(['code' => 1, 'msg' => '不支持该格式的文件上传']);
        }

        $relativeDir = 'files/' . date('Ymd');
        $baseDir = $this->root() . '/' . $relativeDir;
        if (!is_dir($baseDir) && !@mkdir($baseDir, 0755, true) && !is_dir($baseDir)) {
            return json(['code' => 1, 'msg' => '无法创建上传目录']);
        }
        try {
            $name = bin2hex(random_bytes(16)) . ($ext !== '' ? '.' . $ext : '');
        } catch (Throwable $e) {
            return json(['code' => 1, 'msg' => '生成文件名失败']);
        }
        try {
            $file->move($baseDir . '/' . $name);
        } catch (Throwable $e) {
            return json(['code' => 1, 'msg' => '保存文件失败']);
        }
        if (!is_file($baseDir . '/' . $name)) {
            return json(['code' => 1, 'msg' => '保存文件失败']);
        }

        $rel = $relativeDir . '/' . $name;
        return json([
            'code' => 0,
            'msg' => '上传成功',
            'data' => [
                'url' => $this->url($rel),
                'name' => $originalName,
                'size' => $size,
            ],
        ]);
    }

    /**
     * 栏目分类（用于按文章所属分类筛选附件）
     * @return array<int, array{id:int, name:string, depth:int}>
     */
    protected function articleCategories(): array
    {
        $categories = Category::orderBy('sort', 'desc')->orderBy('id')->get();
        return Category::treeOptions($categories);
    }

    /**
     * 取得指定栏目及其所有子栏目的 ID
     * @return int[]
     */
    protected function categoryTreeIds(int $categoryId): array
    {
        $categories = Category::get(['id', 'parent_id']);
        $children = [];
        foreach ($categories as $category) {
            $children[(int)$category->parent_id][] = (int)$category->id;
        }
        $ids = [];
        $stack = [$categoryId];
        while ($stack) {
            $id = array_pop($stack);
            if (isset($ids[$id])) {
                continue;
            }
            $ids[$id] = true;
            foreach ($children[$id] ?? [] as $childId) {
                $stack[] = $childId;
            }
        }
        return array_keys($ids);
    }

    /**
     * 收集指定栏目下文章引用到的附件相对路径
     * @return array<string, bool>
     */
    protected function articleAttachmentPaths(int $categoryId): array
    {
        $categoryIds = $this->categoryTreeIds($categoryId);
        if (!$categoryIds) {
            return [];
        }
        $paths = [];
        $articles = Article::whereIn('category_id', $categoryIds)->get(['thumb', 'content']);
        foreach ($articles as $article) {
            $this->collectAttachmentPaths((string)$article->thumb, $paths);
            $this->collectAttachmentPaths((string)$article->content, $paths);
        }
        return $paths;
    }

    /**
     * 从文章缩略图或正文里提取 TOOLCMS 上传目录的附件路径
     * @param array<string, bool> $paths
     */
    protected function collectAttachmentPaths(string $text, array &$paths): void
    {
        if ($text === '') {
            return;
        }
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!preg_match_all('#/app/toolcms/upload/([^\s"\'<>()\[\]]+)#i', $text, $matches)) {
            return;
        }
        foreach ($matches[1] as $rel) {
            $rel = rawurldecode($rel);
            $rel = explode('?', $rel, 2)[0];
            $rel = explode('#', $rel, 2)[0];
            $rel = ltrim(str_replace('\\', '/', $rel), '/');
            if ($rel !== '' && $this->isAllowed($rel)) {
                $paths[$rel] = true;
            }
        }
    }

    /**
     * TOOLCMS 上传目录
     */
    protected function root(): string
    {
        return rtrim(base_path('plugin/toolcms/public/upload'), '/\\');
    }

    /**
     * 相对路径转可访问地址
     */
    protected function url(string $rel): string
    {
        $segments = array_map('rawurlencode', explode('/', $rel));
        return '/app/toolcms/upload/' . implode('/', $segments);
    }

    /**
     * 是否允许显示/删除该相对路径
     */
    protected function isAllowed(string $rel): bool
    {
        $rel = str_replace('\\', '/', trim($rel));
        if ($rel === '' || str_starts_with($rel, '/') || str_contains($rel, '..') || str_contains($rel, "\0")) {
            return false;
        }
        foreach (explode('/', $rel) as $segment) {
            if ($segment === '' || str_starts_with($segment, '.')) {
                return false;
            }
        }
        $ext = strtolower((string)pathinfo($rel, PATHINFO_EXTENSION));
        return !in_array($ext, self::FORBIDDEN_EXT, true);
    }
}
