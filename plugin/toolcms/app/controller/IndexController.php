<?php

namespace plugin\toolcms\app\controller;

use plugin\toolcms\app\model\Article;
use plugin\toolcms\app\model\Category;
use plugin\toolcms\app\model\ContentCategory;
use plugin\toolcms\app\model\ContentRecord;
use plugin\toolcms\app\model\Comment;
use plugin\toolcms\app\model\Page;
use plugin\toolcms\app\model\UserHistory;
use plugin\toolcms\app\model\Tag;
use plugin\toolcms\app\model\User;
use plugin\toolcms\app\admin\service\FieldService;
use plugin\toolcms\app\admin\service\ModelService;
use plugin\toolcms\app\admin\service\ThemeService;
use plugin\toolcms\app\service\ContentBinding;
use plugin\toolcms\app\service\Hook;
use support\Request;
use support\Response;
use plugin\toolcms\app\service\Paginator;

class IndexController
{
    protected $noNeedLogin = '*';

    /**
     * 通用文章列表（全部通过参数控制）
     * 支持参数：category_id, tag_id, keyword, is_top, is_recommend, status, page, limit
     * @param Request $request
     * @return Response
     */
    public function list(Request $request): Response
    {
        // 搜索统一走干净地址 /search/{关键词}/：?keyword= 形式 301 过去
        $keyword = trim((string) $request->get('keyword', ''));
        if ($keyword !== '') {
            $page = (int) $request->get('page', 1);
            return redirect(
                $this->frontBase() . '/search/' . rawurlencode($keyword) . '/' . ($page > 1 ? 'page/' . $page . '/' : ''),
                301
            );
        }

        // 首页设在根域名时，/app/toolcms/list 统一到 /（分页到 /page/{num}/）
        if (config('plugin.toolcms.routing.home_mode', 'app') === 'root'
            && trim((string) $request->path(), '/') === 'app/toolcms/list'
            && !$request->get('category_id') && !$request->get('tag_id') && !$request->get('keyword')
            && config('plugin.toolcms.routing.enable_301', true)) {
            $page = (int) $request->get('page', 1);
            return redirect($page > 1 ? '/page/' . $page . '/' : '/', 301);
        }

        return $this->renderList($request);
    }

    /**
     * 首页分页 /page/{页码}/（首页设在根域名时使用）
     * @param Request $request
     * @param string $page
     * @return Response
     */
    public function listPage(Request $request, string $page): Response
    {
        $pageNum = (int) $page;
        if ($pageNum < 1) {
            $pageNum = 1;
        }
        // /page/1/ 规范到 /
        if ($pageNum === 1 && config('plugin.toolcms.routing.enable_301', true)) {
            return redirect('/', 301);
        }
        return $this->renderList($request, null, null, $pageNum);
    }

    /**
     * 标签页 /{标签前缀}/{标签别名}/
     * @param Request $request
     * @param string $tagSlug
     * @return Response
     */
    public function tag(Request $request, string $tagSlug): Response
    {
        return $this->doTag($request, $tagSlug, null);
    }

    /**
     * 标签分页 /{标签前缀}/{标签别名}/page/{页码}/
     * @param Request $request
     * @param string $tagSlug
     * @param string $page
     * @return Response
     */
    public function tagPage(Request $request, string $tagSlug, string $page): Response
    {
        return $this->doTag($request, $tagSlug, $page);
    }

    /**
     * 标签页渲染（分页参数由路由传入，避免可选参数影响控制器注入）
     */
    private function doTag(Request $request, string $tagSlug, ?string $page): Response
    {
        $key = trim(urldecode($tagSlug));
        $mode = (string) config('plugin.toolcms.routing.tag_key', 'slug');
        $tag = $this->findTag($key, $mode);
        if (!$tag) {
            return $this->notFound($request);
        }
        // renderPathPage 会把非规范地址 301 到 $tag->link()
        return $this->renderPathPage($request, $tag->link(), $page, null, $tag);
    }

    /**
     * 按 tag_key 指定的方式查标签
     * @param string $key 路由里的标签段（别名 / ID / 名称）
     * @param string $mode routing.tag_key：slug | id | name
     * @return Tag|null
     */
    private function findTag(string $key, string $mode): ?Tag
    {
        if ($key === '') {
            return null;
        }
        $field = in_array($mode, ['slug', 'id', 'name'], true) ? $mode : 'slug';
        if ($field === 'id' && !ctype_digit($key)) {
            return null;
        }
        return Tag::visible()
            ->where($field, $field === 'id' ? (int) $key : $key)
            ->first();
    }

    /**
     * 栏目/标签页地址规范化：分页统一走 /page/{num}/，?page= 与缺尾斜杠都 301 过去
     * @param Request $request
     * @param string $baseLink 栏目或标签的规范地址（以 / 结尾）
     * @param string|null $page 路由里的页码
     * @param ContentCategory|null $category
     * @param Tag|null $tag
     * @return Response
     */
    private function renderPathPage(Request $request, string $baseLink, ?string $page = null, ?ContentCategory $category = null, ?Tag $tag = null, bool $skipCanonical = false): Response
    {
        $query = $request->get();
        $pageNum = $page !== null ? (int) $page : (int) ($query['page'] ?? 1);
        if ($pageNum < 1) {
            $pageNum = 1;
        }
        $pageFromQuery = $page === null && isset($query['page']);
        unset($query['page']);
        $qs = $query ? '?' . http_build_query($query) : '';
        $canonicalPath = $baseLink . ($pageNum > 1 ? 'page/' . $pageNum . '/' : '');
        $currentPath = '/' . ltrim((string) $request->path(), '/');
        if (!$skipCanonical && config('plugin.toolcms.routing.enable_301', true) && ($pageFromQuery || urldecode($currentPath) !== urldecode($canonicalPath))) {
            return redirect($canonicalPath . $qs, 301);
        }
        return $this->renderList($request, $category, $tag, $pageNum);
    }

    /**
     * 分类栏目页 /{分类别名}/
     * @param Request $request
     * @param string $catSlug
     * @return Response
     */
    public function category(Request $request, string $catSlug): Response
    {
        return $this->doCategory($request, $catSlug, null);
    }

    /**
     * 栏目分页 /{分类别名}/page/{页码}/
     * @param Request $request
     * @param string $catSlug
     * @param string $page
     * @return Response
     */
    public function categoryPage(Request $request, string $catSlug, string $page): Response
    {
        return $this->doCategory($request, $catSlug, $page);
    }

    /**
     * 栏目页渲染（分页参数由路由传入，避免可选参数影响控制器注入）
     */
    private function doCategory(Request $request, string $catSlug, ?string $page): Response
    {
        $key = trim(urldecode($catSlug));
        $mode = (string) config('plugin.toolcms.routing.category_key', 'slug');
        $category = $this->findCategory($key, $mode);
        if (!$category) {
            return $this->notFound($request);
        }
        // renderPathPage 会把非规范地址 301 到 $category->link()
        // 栏目绑定了外部域名 / URL 时不再按当前请求路径强跳，避免跨域 301 循环
        return $this->renderPathPage($request, $category->link(), $page, $category, null, ContentBinding::hasDomain($category->domain));
    }

    /**
     * 按 category_key 指定的方式查栏目
     * @param string $key 路由里的栏目段（别名 / ID）
     * @param string $mode routing.category_key：slug | id
     * @return ContentCategory|null
     */
    private function findCategory(string $key, string $mode)
    {
        if ($key === '') {
            return null;
        }
        if ($mode === 'id') {
            if (!ctype_digit($key)) {
                return null;
            }
            return ContentCategory::forModel(ModelService::DEFAULT_KEY)->newQuery()
                ->where('id', (int) $key)
                ->where('status', 1)
                ->first();
        }
        return ModelService::findCategoryBySlug($key);
    }

    /**
     * 分类下的文章详情 /{栏目地址}/{文章别名}.html
     * @param Request $request
     * @param string $catSlug
     * @param string $key
     * @return Response
     */
    public function categoryDetail(Request $request, string $catSlug, string $key): Response
    {
        $mode = (string) config('plugin.toolcms.routing.category_key', 'slug');
        $category = $this->findCategory(trim(urldecode($catSlug)), $mode);
        if (!$category) {
            return $this->notFound($request);
        }
        $article = $this->findArticle($key, $category->modelKey());
        if (!$article) {
            return $this->notFound($request);
        }
        $actual = $article->category ? $article->category->routeKey() : '';
        if ($actual !== '' && urldecode($catSlug) !== $actual) {
            return redirect($article->link(), 301);
        }
        return $this->detail($request, $key, $article);
    }

    /**
     * 按别名查内容；传入模型时只查该模型，否则默认文章模型。
     * @param string $key
     * @param string|null $modelKey
     * @return ContentRecord|null
     */
    private function findArticle(string $key, ?string $modelKey = null)
    {
        $key = urldecode($key);
        $suffix = (string) config('plugin.toolcms.routing.article_suffix', '.html');
        $clean = $suffix !== '' && substr($key, -strlen($suffix)) === $suffix ? substr($key, 0, -strlen($suffix)) : $key;
        $query = ContentRecord::forModel($modelKey ?: ModelService::DEFAULT_KEY)->newQuery();
        return $query->visible()
            ->where('slug', $clean)
            ->with(['category', 'user', 'tags'])
            ->first();
    }

    /**
     * 直接详情地址不带模型时，依次在已启用模型里按 slug 查找。
     */
    private function findArticleAcrossModels(string $key): ?ContentRecord
    {
        $article = $this->findArticle($key);
        if ($article) {
            return $article;
        }
        foreach (ModelService::enabled() as $model) {
            if ((int)($model['is_default'] ?? 0) === 1) {
                continue;
            }
            $article = $this->findArticle($key, (string)$model['key']);
            if ($article) {
                return $article;
            }
        }
        return null;
    }

    /**
     * 列表渲染（分类页与参数页共用）
     * @param Request $request
     * @param ContentCategory|null $activeCategory
     * @return Response
     */
    private function renderList(Request $request, ?ContentCategory $activeCategory = null, ?Tag $activeTag = null, ?int $page = null, ?string $keyword = null): Response
    {
        $categoryId = $activeCategory ? $activeCategory->id : $request->get('category_id');
        $tagId = $activeTag ? $activeTag->id : $request->get('tag_id');
        $keyword = $keyword !== null ? trim($keyword) : trim((string) $request->get('keyword', ''));
        $page = $page !== null && $page > 0 ? $page : (int) $request->get('page', 1);
        $limit = 10;

        $modelKey = $activeCategory ? ($activeCategory->modelKey() ?: ModelService::DEFAULT_KEY) : ModelService::DEFAULT_KEY;
        $crossModelSearch = $keyword !== '' && !$categoryId && !$tagId;
        $crossModelTag = $activeTag !== null && !$activeCategory;
        $homeModelKeys = [];
        $isHomeRequest = !$activeCategory && !$activeTag && !$categoryId && !$tagId && $keyword === '';
        if ($isHomeRequest) {
            $homeModelKeys = (array) Hook::filter('toolcms.front.home.models', [], $request);
            $homeModelKeys = array_values(array_filter(array_map('strval', $homeModelKeys)));
            if ($homeModelKeys) {
                $modelKey = $homeModelKeys[0];
            }
        }
        $aggregateModels = $crossModelSearch ? array_map(static fn($m) => (string)$m['key'], ModelService::enabled()) : $homeModelKeys;
        if ($crossModelTag) {
            $aggregateModels = array_map(static fn($m) => (string)$m['key'], ModelService::enabled());
        }
        $aggregate = $crossModelSearch || $crossModelTag || $homeModelKeys !== [];
        $articles = [];
        $articleTotal = 0;

        if ($aggregate) {
            // 全站搜索跨全部启用模型；站点首页按 home_models 聚合，先算各模型命中数，再按模型顺序切片。
            $offset = ($page - 1) * $limit;
            $remaining = $limit;
            foreach ($aggregateModels as $aggregateKey) {
                try {
                    $mQuery = ContentRecord::forModel($aggregateKey)->newQuery()->visible();
                } catch (\Throwable $e) {
                    continue;
                }
                if ($keyword !== '') {
                    $mQuery->where(function ($q) use ($keyword) {
                        $q->where('title', 'like', "%{$keyword}%")
                            ->orWhere('content', 'like', "%{$keyword}%")
                            ->orWhere('summary', 'like', "%{$keyword}%");
                    });
                }
                if ($tagId) {
                    $mQuery->whereHas('tags', function ($q) use ($tagId) {
                        $q->where('toolcms_tags.id', $tagId);
                    });
                }
                $mQuery = Hook::filter('toolcms.front.list.query', $mQuery, $request, 0, 0);
                $count = (int) (clone $mQuery)->count();
                $articleTotal += $count;
                if ($remaining <= 0 || $offset >= $count) {
                    $offset -= $count;
                    continue;
                }
                $rows = $mQuery->orderBy('is_top', 'desc')->orderBy('id', 'desc')
                    ->with('category')
                    ->offset($offset)->limit($remaining)->get()->all();
                foreach ($rows as $row) {
                    $articles[] = $row;
                }
                $remaining -= count($rows);
                $offset = 0;
            }
        } else {
            $query = ContentRecord::forModel($modelKey)->newQuery()->visible();

            if ($categoryId) {
                $query->where('category_id', $categoryId);
            }
            if ($tagId) {
                $query->whereHas('tags', function ($q) use ($tagId) {
                    $q->where('toolcms_tags.id', $tagId);
                });
            }

            if ($keyword) {
                $query->where(function ($q) use ($keyword) {
                    $q->where('title', 'like', "%{$keyword}%")
                        ->orWhere('content', 'like', "%{$keyword}%")
                        ->orWhere('summary', 'like', "%{$keyword}%");
                });
            }

            // TOOLCMS 插件扩展：列表查询、分页地址可在本文过滤/改写入参（筛选插件、地区插件等）
            $query = Hook::filter('toolcms.front.list.query', $query, $request, $categoryId, $tagId);

            $articles = $query->orderBy('is_top', 'desc')
                ->orderBy('id', 'desc')
                ->with('category')
                ->paginate($limit, ['*'], 'page', $page);
            $articleTotal = $articles->total();
        }

        // 计算每篇文章的封面：文章缩略图 > 文章内容第一张图 > 分类缩略图；都没有则为空（前台不显示图）
        $this->decorateArticles($articles);

        if ($keyword !== '') {
            // 搜索结果分页：/search/{关键词}/page/{页码}/（应用模式下加 /app/toolcms 前缀）
            $pageUrl = $this->frontBase() . '/search/' . rawurlencode($keyword) . '/page/(:num)/';
        } elseif ($activeTag && trim((string) $activeTag->slug) !== '') {
            $pageUrl = $activeTag->link() . 'page/(:num)/';
        } elseif ($activeCategory && trim((string) $activeCategory->slug) !== '') {
            $pageUrl = $activeCategory->link() . 'page/(:num)/';
        } elseif (config('plugin.toolcms.routing.home_mode', 'app') === 'root') {
            $pageUrl = '/page/(:num)/';
        } else {
            $params = $request->only(['category_id', 'tag_id', 'keyword']);
            $pageUrl = '/app/toolcms/list?page=(:num)' . ($params ? '&' . http_build_query($params) : '');
        }

        // 插件补充分页地址（如筛选参数、地区参数），确保翻页不丢条件
        $pageUrl = Hook::filter('toolcms.front.list.page_url', $pageUrl, $request, $categoryId, $tagId);

        $paginator = new Paginator(
            $articleTotal,
            $limit,
            $page,
            $pageUrl
        );

        $categories = ContentCategory::forModel($modelKey)->newQuery()->where('status', 1)
            ->orderBy('sort', 'desc')
            ->withCount(['articles' => function ($query) {
                $query->visible();
            }])
            ->get();
        $categoryTree = $this->buildCategoryTree($categories);
        // 列表页栏目切换：分类页显示同级栏目，其他列表页显示顶级栏目
        $listParentId = $activeCategory ? (int) ($activeCategory->parent_id ?? 0) : 0;
        $categorySiblings = $categories->filter(function ($item) use ($listParentId) {
            return (int) ($item->parent_id ?? 0) === $listParentId;
        })->values();
        if ($categorySiblings->isEmpty()) {
            $categorySiblings = $categories->filter(function ($item) {
                return (int) ($item->parent_id ?? 0) === 0;
            })->values();
        }

        $tags = Tag::visible()
            ->orderBy('sort', 'desc')
            ->get();
        Tag::applyContentCounts($tags);

        // 页面标题和侧边栏提示自动化
        $title = '文章列表';
        $metaTitle = '';
        $sidebarTitle = '筛选条件';
        $sidebarContent = [];
        $category = null;
        $categoryCover = null;
        $tag = null;
        // 统一列表页的动态字段：标题 / 简介 / 头像或缩略图 / 数量 / 面包屑，模板 list.php 不再按页面类型分叉
        $listKind = 'list';
        $listTitle = '文章列表';
        $listDescription = '';
        $listAvatar = '';
        $listKeyword = '';
        $listBreadcrumb = [
            ['name' => '首页', 'url' => toolcms_home_url()],
            ['name' => '文章列表', 'url' => ''],
        ];
        if ($categoryId) {
            $category = $activeCategory ?: $categories->where('id', $categoryId)->first();
            $title = ($category ? $category->name : '分类') . ' - 文章列表';
            $metaTitle = $category ? $category->name : '';
            $sidebarContent[] = '分类：' . ($category ? $category->name : $categoryId);
            // 分类封面：分类缩略图优先；分类没传图时回退到分类下文章的图（文章缩略图或文中首图）；都没有则不显示
            if ($category && $category->thumb) {
                $categoryCover = $category->thumb;
            } else {
                foreach ($articles as $article) {
                    $articleImage = $article->thumb ?: $this->extractFirstImage($article->content);
                    if ($articleImage) {
                        $categoryCover = $articleImage;
                        break;
                    }
                }
            }
            $listKind = 'category';
            $listTitle = $category ? $category->name : '分类';
            $listDescription = $category ? (string) ($category->description ?? '') : '';
            $listAvatar = (string) $categoryCover;
            $listBreadcrumb = [
                ['name' => '首页', 'url' => toolcms_home_url()],
                ['name' => $listTitle, 'url' => ''],
            ];
        }
        if ($tagId) {
            $tag = $activeTag ?: $tags->where('id', $tagId)->first();
            $title = ($tag ? $tag->name : '标签') . ' - 文章列表';
            $metaTitle = $tag ? $tag->name : '';
            $sidebarContent[] = '标签：' . ($tag ? $tag->name : $tagId);
            $listKind = 'tag';
            $listTitle = $tag ? $tag->name : '标签';
            $listDescription = $tag && trim((string) ($tag->description ?? '')) !== ''
                ? (string) $tag->description
                : '包含该标签的全部文章。';
            $listAvatar = '';
            $listBreadcrumb = [
                ['name' => '首页', 'url' => toolcms_home_url()],
                ['name' => '标签', 'url' => toolcms_front_url('/tags/')],
                ['name' => $listTitle, 'url' => ''],
            ];
        }
        if ($keyword) {
            $title = '搜索：' . $keyword . ' - 文章列表';
            $metaTitle = '搜索：' . $keyword;
            $sidebarContent[] = '关键词：' . $keyword;
            $listKind = 'search';
            $listTitle = '搜索：“' . $keyword . '”';
            $listDescription = '按标题、摘要与正文匹配的结果。';
            $listAvatar = '';
            $listKeyword = $keyword;
            $listBreadcrumb = [
                ['name' => '首页', 'url' => toolcms_home_url()],
                ['name' => '搜索', 'url' => ''],
            ];
        }

        // 首页（含根域名首页）才走 hero 版式，其余全部走行式列表
        $currentPath = '/' . trim((string) $request->path(), '/');
        $isHome = !$categoryId && !$tagId && $keyword === ''
            && in_array($currentPath, ['/', '/app/toolcms'], true);
        // 站群目录模式：/prefix/ 与 /prefix/app/toolcms/ 也属于分站首页
        $isHome = (bool) Hook::filter('toolcms.front.is_home', $isHome, $request);

        $baseTheme = ThemeService::active();
        $defaultTemplate = $isHome && ThemeService::has('index/index', $baseTheme) ? 'index/index' : 'index/list';
        $model = ModelService::get($modelKey);
        $modelTemplate = $activeCategory
            ? trim((string)($model['category_template'] ?? ''))
            : trim((string)($model['list_template'] ?? ''));
        if ($modelTemplate !== '' && ThemeService::has($modelTemplate, $baseTheme)) {
            $defaultTemplate = $modelTemplate;
        }
        [$renderTheme, $template] = ThemeService::resolveContentTemplate($defaultTemplate, $activeCategory->theme ?? '', $baseTheme);
        $themeBase = ThemeService::base($renderTheme);
        // 栏目绑定域名时，canonical 指向绑定域名下的绝对地址
        $canonical = null;
        if ($activeCategory && ContentBinding::hasDomain($activeCategory->domain)) {
            $canonical = $activeCategory->link();
            if ($page > 1) {
                $canonical = rtrim($canonical, '/') . '/page/' . $page . '/';
            }
        }
        // 主题引擎由 theme.php 的 engine 决定：Blade 主题走 view()，Smarty 语法主题走 SmartyTemplate
        // toolcms.front.list.data：插件可在渲染前追加/修改模板变量（如侧栏模块、广告位）
        $data = Hook::filter('toolcms.front.list.data', [
            'themeBase' => $themeBase,
            'canonical' => $canonical,
            'title' => $title,
            'metaTitle' => $metaTitle,
            'keyword' => $keyword,
            'modelKey' => $modelKey,
            'model' => $model,
            'models' => ModelService::enabled(),
            'homeModels' => $homeModelKeys,
            'aggregateModels' => $aggregateModels,
            'tag' => $tag,
            'isHome' => $isHome,
            'listKind' => $listKind,
            'listTitle' => $listTitle,
            'listDescription' => $listDescription,
            'listAvatar' => $listAvatar,
            'listKeyword' => $listKeyword,
            'listCount' => $articleTotal,
            'listBreadcrumb' => $listBreadcrumb,
            'articles' => $articles,
            'articleTotal' => $articleTotal,
            'categories' => $categories,
            'categoryTree' => $categoryTree,
            'categorySiblings' => $categorySiblings,
            'tags' => $tags,
            'paginator' => $paginator,
            'sidebarTitle' => $sidebarTitle,
            'sidebarContent' => $sidebarContent,
            'params' => $request->get(),
            'category' => $category,
            'categoryCover' => $categoryCover,
        ], $request);
        // 首页走 index/index，列表页走 index/list；内容 theme 可在当前主题内换模板，也可切到其他已安装主题
        return ThemeService::render($template, $data, $renderTheme);
    }

    /**
     * 批量补文章封面：缩略图 > 正文首图 > 分类缩略图
     * @param iterable $articles
     * @return void
     */
    protected function decorateArticles($articles): void
    {
        foreach ($articles as $article) {
            $article->setAttribute('model_key', $article->modelKey() ?: ModelService::DEFAULT_KEY);
            $cover = $article->thumb;
            if (!$cover) {
                $cover = $this->extractFirstImage($article->content);
            }
            if (!$cover && $article->category) {
                $cover = $article->category->thumb;
            }
            $article->cover = $cover;
        }
    }

    /**
     * 从 Markdown/HTML 内容中提取第一张图片的 URL
     * @param string|null $content
     * @return string|null
     */
    protected function extractFirstImage(?string $content): ?string
    {
        if (!$content) {
            return null;
        }
        // Markdown 图片：![alt](url "title")
        if (preg_match('/!\[[^\]]*\]\(\s*(\S+?)\s*(\s+"[^"]*")?\)/', $content, $matches)) {
            return $matches[1];
        }
        // HTML 图片：<img src="url">
        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $matches)) {
            return $matches[1];
        }
        return null;
    }

    /**
     * 文章详情
     * @param Request $request
     * @param string $key 文章 slug，可带后缀
     * @return Response
     */
    public function detail(Request $request, string $key, ?ContentRecord $article = null): Response
    {
        $rawKey = (string) $key;
        // 路由参数可能是编码形式，先解码（对已解码的字符串无副作用）
        $rawKey = urldecode($rawKey);
        $suffix = (string) config('plugin.toolcms.routing.article_suffix', '.html');
        $clean = $suffix !== '' && substr($rawKey, -strlen($suffix)) === $suffix ? substr($rawKey, 0, -strlen($suffix)) : $rawKey;

        // 按 slug 精确匹配；分类路由已给出模型上下文
        if ($article === null) {
            $article = $this->findArticleAcrossModels($clean);
        }

        if (!$article) {
            return $this->notFound($request);
        }
        $modelKey = $article->modelKey() ?: ModelService::DEFAULT_KEY;
        // 主题评论表单可直接取用，避免多模型下只按 article_id 混淆
        $article->setAttribute('model_key', $modelKey);

        // 前台只展示启用状态的标签，隐藏的标签不显示
        $article->setRelation('tags', $article->tags()->where('status', 1)->get());

        // 统一到规范地址（/{分类别名}/{文章别名}.html），其他写法 301 过去（可在后台关闭跳转）
        // 文章或所属栏目绑定了域名时跳过路径跳转，避免跨域 301 循环
        $boundDomain = ContentBinding::hasDomain($article->domain)
            || ($article->category && ContentBinding::hasDomain($article->category->domain));
        $canonical = $article->link();
        $fullLink = preg_match('#^https?://#i', $canonical) ? $canonical : ContentBinding::scheme() . '://' . ((string) ($request->header('host') ?: request()->host())) . $canonical;
        $article->setAttribute('full_link', $fullLink);
        $currentPath = '/' . ltrim((string) $request->path(), '/');
        if (!$boundDomain && config('plugin.toolcms.routing.enable_301', true) && urldecode($currentPath) !== urldecode($canonical)) {
            return redirect($canonical, 301);
        }

        $id = (int) $article->id;

        // 检查用户是否收藏了该文章
        $article->is_favorite = false;
        if (session('user') && class_exists('\plugin\toolcms\app\model\UserLike')) {
            $article->is_favorite = \plugin\toolcms\app\model\UserLike::where('user_id', session('user.id'))
                ->where('model_key', $modelKey)
                ->where('article_id', $id)
                ->exists();
        }

        // 更新浏览量
        $article->increment('views');

        // 记录用户浏览历史
        if (session('user')) {
            UserHistory::updateOrCreate(
                ['user_id' => session('user.id'), 'model_key' => $modelKey, 'article_id' => $id],
                ['updated_at' => date('Y-m-d H:i:s')]
            );
        }

        // 获取相关文章：优先同标签随机 6 篇，不足时用同分类随机补齐
        $articleTags = $article->getRelation('tags');
        $tagIds = [];
        if ($articleTags && is_iterable($articleTags)) {
            foreach ($articleTags as $articleTag) {
                $tagId = (int) ($articleTag->id ?? 0);
                if ($tagId > 0) {
                    $tagIds[] = $tagId;
                }
            }
        }
        $relatedBase = $article->newQuery()->visible()
            ->where('id', '<>', $article->id)
            ->with('category');
        if ($tagIds) {
            $relatedBase->whereHas('tags', function ($q) use ($tagIds) {
                $q->whereIn('toolcms_tags.id', $tagIds);
            });
        } elseif ((int) $article->category_id > 0) {
            $relatedBase->where('category_id', $article->category_id);
        }
        $relatedArticles = $relatedBase->inRandomOrder()->limit(6)->get();
        if ($relatedArticles->count() < 6 && (int) $article->category_id > 0) {
            $fillBase = $article->newQuery()->visible()
                ->where('id', '<>', $article->id)
                ->where('category_id', $article->category_id)
                ->with('category');
            $existingIds = $relatedArticles->pluck('id')->all();
            if ($existingIds) {
                $fillBase->whereNotIn('id', $existingIds);
            }
            $fill = $fillBase->inRandomOrder()->limit(6 - $relatedArticles->count())->get();
            $relatedArticles = $relatedArticles->concat($fill);
        }
        $this->decorateArticles($relatedArticles);

        // 获取最新发布：与原版详情侧栏一致，取最新 9 篇
        $latestArticles = $article->newQuery()->visible()
            ->with('category')
            ->orderBy('id', 'desc')
            ->limit(9)
            ->get();
        $this->decorateArticles($latestArticles);

        // 上一篇 / 下一篇：同分类内按 id 相邻（id 越大越新）
        $siblingBase = $article->newQuery()->visible();
        if ((int) $article->category_id > 0) {
            $siblingBase->where('category_id', $article->category_id);
        }
        $prevArticle = (clone $siblingBase)->where('id', '<', $id)->orderBy('id', 'desc')->first();
        $nextArticle = (clone $siblingBase)->where('id', '>', $id)->orderBy('id', 'asc')->first();

        // 获取分类列表，并统计文章数量
        $categories = ContentCategory::forModel($modelKey)->newQuery()->where('status', 1)
            ->orderBy('sort', 'desc')
            ->withCount(['articles' => function ($query) {
                $query->visible();
            }])
            ->get();
        $categoryTree = $this->buildCategoryTree($categories);
        // 详情侧栏“栏目分类”按原版显示同级栏目，而不是整棵树
        $articleCategory = $article->category;
        $siblingParentId = (int) ($articleCategory->parent_id ?? 0);
        $categorySiblings = $categories->filter(function ($item) use ($siblingParentId) {
            return (int) ($item->parent_id ?? 0) === $siblingParentId;
        })->values();
        if ($categorySiblings->isEmpty()) {
            $categorySiblings = $categories->filter(function ($item) {
                return (int) ($item->parent_id ?? 0) === 0;
            })->values();
        }

        // 获取标签列表，并统计文章数量
        $tags = Tag::visible()
            ->orderBy('sort', 'desc')
            ->get();
        Tag::applyContentCounts($tags);

        // 获取文章评论（如有评论功能，可根据实际情况调整）
        $comments = Comment::where('article_id', $id)
            ->where('model_key', $modelKey)
            ->where('status', 1)
            ->where('parent_id', 0)
            ->with(['replies'])
            ->orderBy('id', 'desc')
            ->get();
        // 获取这个文章，用户点赞过的所有的评论id
        $liked_comments = \plugin\toolcms\app\model\CommentLike::where('user_id', session('user.id'))
            ->where('article_id', $id)
            ->pluck('comment_id')
            ->toArray();
        // dump($liked_comments);
        // 作者页链接统一用用户名，没有用户名时回退用户 ID
        $authorKey = trim((string) ($article->user->username ?? ''));
        if ($authorKey === '') {
            $authorKey = (string) $article->user_id;
        }
        $article->author_url = $this->frontBase() . '/author/' . rawurlencode($authorKey) . '/';

        $baseTheme = ThemeService::active();
        $defaultTemplate = ThemeService::has('index/article', $baseTheme) ? 'index/article' : 'index/detail';
        $model = ModelService::get($modelKey);
        $modelTemplate = trim((string)($model['detail_template'] ?? ''));
        if ($modelTemplate !== '' && ThemeService::has($modelTemplate, $baseTheme)) {
            $defaultTemplate = $modelTemplate;
        }
        [$renderTheme, $template] = ThemeService::resolveContentTemplate($defaultTemplate, $article->theme ?? '', $baseTheme);
        $themeBase = ThemeService::base($renderTheme);
        // toolcms.front.detail.data：插件可在渲染前修改文章页变量（如追加相关推荐、版权声明）
        $data = Hook::filter('toolcms.front.detail.data', [
            'themeBase' => $themeBase,
            'canonical' => $boundDomain ? $canonical : null,
            'article' => $article,
            'modelKey' => $modelKey,
            'model' => $model,
            'models' => ModelService::enabled(),
            'relatedArticles' => $relatedArticles,
            'latestArticles' => $latestArticles,
            'prevArticle' => $prevArticle,
            'nextArticle' => $nextArticle,
            'categories' => $categories,
            'categoryTree' => $categoryTree,
            'categorySiblings' => $categorySiblings,
            'tags' => $tags,
            'comments' => $comments,
            'liked_comments' => $liked_comments,
            'listKind' => 'detail',
            'listTitle' => (string) $article->title,
            'listDescription' => (string) ($article->summary ?: ''),
            'listAvatar' => (string) ($article->thumb ?: ''),
            'listKeyword' => '',
            'listBreadcrumb' => [
                ['name' => '首页', 'url' => toolcms_home_url()],
                ['name' => (string) $article->title, 'url' => ''],
            ],
        ], $request);
        // 平铺主题用 article.php；旧主题没有该模板时继续用 index/detail
        return ThemeService::render($template, $data, $renderTheme);
    }

    /**
     * 单页详情（关于我们、联系方式等）
     * @param Request $request
     * @param string $slug
     * @return Response
     */
    public function page(Request $request, string $slug): Response
    {
        $clean = urldecode((string) $slug);
        $suffix = (string) config('plugin.toolcms.routing.article_suffix', '.html');
        if ($suffix !== '' && substr($clean, -strlen($suffix)) === $suffix) {
            $clean = substr($clean, 0, -strlen($suffix));
        }

        $page = Page::where('slug', $clean)->where('status', 1)->first();
        if (!$page) {
            return $this->notFound($request);
        }

        // 统一到规范地址：根域名模式 /别名.html，应用模式 /app/toolcms/别名.html
        // 绑定域名时跳过路径跳转，避免跨域 301 循环
        $boundDomain = ContentBinding::hasDomain($page->domain);
        $canonical = $page->link();
        $currentPath = '/' . ltrim((string) $request->path(), '/');
        if (!$boundDomain && config('plugin.toolcms.routing.enable_301', true) && urldecode($currentPath) !== urldecode($canonical)) {
            return redirect($canonical, 301);
        }

        $id = (int) $page->id;
        $pageFields = FieldService::values('page', $id);

        // 前台自定义字段：图片/文件输出 HTML，其余输出已映射选项名称的纯文本
        $pageFieldRows = [];
        foreach (FieldService::fields('page') as $field) {
            $text = toolcms_field_text('page', $id, (string) $field->name);
            if ($text === '' || ((string) $field->type === 'switch' && $text === '否')) {
                continue;
            }
            $pageFieldRows[] = [
                'label' => (string) $field->label,
                'type' => (string) $field->type,
                'text' => $text,
                'html' => toolcms_field_html('page', $id, (string) $field->name),
            ];
        }

        $pageData = $page->toArray();
        $pageData['updated_at'] = (string)$page->getRawOriginal('updated_at');
        $pageData['link'] = $canonical;
        $pageData['fields'] = $pageFields;

        $categories = Category::where('status', 1)
            ->orderBy('sort', 'desc')
            ->withCount(['articles' => function ($query) {
                $query->visible();
            }])
            ->get();
        $categoryTree = $this->buildCategoryTree($categories);

        $tags = Tag::visible()
            ->orderBy('sort', 'desc')
            ->get();
        Tag::applyContentCounts($tags);

        // 单页侧栏的「热门文章」
        $articles = Article::visible()
            ->orderBy('views', 'desc')
            ->orderBy('id', 'desc')
            ->limit(5)
            ->get();

        $baseTheme = ThemeService::active();
        [$renderTheme, $template] = ThemeService::resolveContentTemplate('index/page', $page->theme ?? '', $baseTheme);
        if (!ThemeService::has($template, $renderTheme)) {
            return $this->notFound($request);
        }
        $themeBase = ThemeService::base($renderTheme);
        $data = Hook::filter('toolcms.front.page.data', [
            'themeBase' => $themeBase,
            'canonical' => $boundDomain ? $canonical : null,
            'title' => (string) $page->title,
            'metaTitle' => (string) ($page->seo_title ?: $page->title),
            'page' => $pageData,
            'pageFields' => $pageFields,
            'pageFieldRows' => $pageFieldRows,
            'articles' => $articles,
            'categories' => $categories,
            'categoryTree' => $categoryTree,
            'tags' => $tags,
        ], $request);

        return ThemeService::render($template, $data, $renderTheme);
    }

    /**
     * 搜索表单入口 /search?keyword=xxx：跳到规范的 /search/{关键词}/
     * 这样模板里的搜索框可以继续用普通 GET 表单，不依赖 JS。
     * @param Request $request
     * @return Response
     */
    public function searchJump(Request $request): Response
    {
        $keyword = trim((string) ($request->get('keyword') ?: $request->get('s', '')));
        if ($keyword === '') {
            return redirect($this->frontBase() . '/');
        }
        $page = (int) $request->get('page', 1);
        return redirect(
            $this->frontBase() . '/search/' . rawurlencode($keyword) . '/' . ($page > 1 ? 'page/' . $page . '/' : ''),
            302
        );
    }

    /**
     * 搜索结果页 /search/{keyword}/
     * @param Request $request
     * @param string $keyword
     * @return Response
     */
    public function search(Request $request, string $keyword): Response
    {
        return $this->doSearch($request, $keyword, null);
    }

    /**
     * 搜索结果分页 /search/{keyword}/page/{页码}/
     * @param Request $request
     * @param string $keyword
     * @param string $page
     * @return Response
     */
    public function searchPage(Request $request, string $keyword, string $page): Response
    {
        return $this->doSearch($request, $keyword, $page);
    }

    /**
     * 搜索页渲染：地址规范化 + 交给 renderList（与分类/标签/作者共用 list.php）
     */
    private function doSearch(Request $request, string $keyword, ?string $page): Response
    {
        $kw = trim(urldecode($keyword));
        if ($kw === '') {
            return redirect('/app/toolcms/list');
        }
        $pageNum = $page !== null ? (int) $page : (int) $request->get('page', 1);
        if ($pageNum < 1) {
            $pageNum = 1;
        }
        $canonical = $this->frontBase() . '/search/' . rawurlencode($kw) . '/' . ($pageNum > 1 ? 'page/' . $pageNum . '/' : '');
        $current = '/' . ltrim((string) $request->path(), '/');
        if (config('plugin.toolcms.routing.enable_301', true) && urldecode($current) !== urldecode($canonical)) {
            return redirect($canonical, 301);
        }
        return $this->renderList($request, null, null, $pageNum, $kw);
    }

    /**
     * 作者页 /author/{用户名}/
     * @param Request $request
     * @param string $authorKey
     * @return Response
     */
    public function author(Request $request, string $author): Response
    {
        return $this->doAuthor($request, $author, null);
    }

    /**
     * 作者页分页 /author/{用户名}/page/{页码}/
     * @param Request $request
     * @param string $authorKey
     * @param string $page
     * @return Response
     */
    public function authorPage(Request $request, string $author, string $page): Response
    {
        return $this->doAuthor($request, $author, $page);
    }

    /**
     * 作者页渲染：作者资料 + 该作者已发布文章
     */
    private function doAuthor(Request $request, string $authorKey, ?string $page): Response
    {
        $key = urldecode(trim($authorKey));
        if ($key === '') {
            return $this->notFound($request);
        }
        // 作者主键是用户名
        $user = User::where('username', $key)->first();
        if (!$user) {
            return $this->notFound($request);
        }

        $uid = (int) $user->id;
        $username = trim((string) $user->username);
        $urlKey = $username !== '' ? $username : (string) $uid;
        $authorPath = '/author/' . rawurlencode($urlKey) . '/';

        $pageNum = $page !== null ? (int) $page : (int) $request->get('page', 1);
        if ($pageNum < 1) {
            $pageNum = 1;
        }
        // 作者页地址固定用用户名，/author/{id}/ 访问时 301 到用户名地址
        $canonical = $this->frontBase() . $authorPath . ($pageNum > 1 ? 'page/' . $pageNum . '/' : '');
        $current = '/' . ltrim((string) $request->path(), '/');
        if (urldecode($current) !== urldecode($canonical)) {
            return redirect($canonical, 301);
        }

        // 作者页与搜索/分类/标签共用 list.php，靠 $list* 变量区分
        $limit = 10;
        $articles = Article::visible()
            ->where('user_id', $uid)
            ->orderBy('is_top', 'desc')
            ->orderBy('id', 'desc')
            ->with('category')
            ->paginate($limit, ['*'], 'page', $pageNum);
        $this->decorateArticles($articles);

        $paginator = new Paginator($articles->total(), $limit, $pageNum, $this->frontBase() . $authorPath . 'page/(:num)/');

        $categories = Category::where('status', 1)
            ->orderBy('sort', 'desc')
            ->withCount(['articles' => function ($query) {
                $query->visible();
            }])
            ->get();
        $categoryTree = $this->buildCategoryTree($categories);

        $tags = Tag::visible()
            ->orderBy('sort', 'desc')
            ->get();
        Tag::applyContentCounts($tags);

        $displayName = trim((string) ($user->nickname ?: $user->username)) ?: ('用户 ' . $uid);

        $data = Hook::filter('toolcms.front.list.data', [
            'themeBase' => ThemeService::base(),
            'title' => $displayName . ' 的文章',
            'metaTitle' => $displayName,
            'isHome' => false,
            'listKind' => 'author',
            'listTitle' => $displayName,
            'listDescription' => '',
            'listAvatar' => (string) ($user->avatar ?? ''),
            'listKeyword' => '',
            'listCount' => $articles->total(),
            'listBreadcrumb' => [
                ['name' => '首页', 'url' => toolcms_home_url()],
                ['name' => '作者', 'url' => ''],
                ['name' => $displayName, 'url' => ''],
            ],
            'sidebarTitle' => '作者信息',
            'sidebarContent' => [
                '作者：' . $displayName,
                '文章数量：' . $articles->total() . ' 篇',
            ],
            'author' => $user,
            'authorName' => $displayName,
            'articleTotal' => $articles->total(),
            'articles' => $articles,
            'categories' => $categories,
            'categoryTree' => $categoryTree,
            'tags' => $tags,
            'paginator' => $paginator,
            'params' => [],
            'category' => null,
        ], $request);
        return ThemeService::render('index/list', $data);
    }

    /**
     * 全部标签页 /tags/
     * @param Request $request
     * @return Response
     */
    public function tags(Request $request): Response
    {
        if (!ThemeService::has('index/tags')) {
            return redirect('/');
        }
        $categories = Category::where('status', 1)
            ->orderBy('sort', 'desc')
            ->withCount(['articles' => function ($query) {
                $query->visible();
            }])
            ->get();
        $categoryTree = $this->buildCategoryTree($categories);
        $tags = Tag::visible()
            ->orderBy('sort', 'desc')
            ->get();
        Tag::applyContentCounts($tags);

        return ThemeService::render('index/tags', [
            'themeBase' => ThemeService::base(),
            'title' => '标签云',
            'metaTitle' => '标签云',
            'categories' => $categories,
            'categoryTree' => $categoryTree,
            'tags' => $tags,
            'params' => [],
        ]);
    }

    /**
     * 前台地址前缀：首页设在根域名时为空，否则为 /app/toolcms
     * @return string
     */
    protected function frontBase(): string
    {
        return config('plugin.toolcms.routing.home_mode', 'app') === 'root' ? '' : '/app/toolcms';
    }

    /**
     * 前台 404：主题有 404 就渲染，否则返回纯文本 404
     * @param Request $request
     * @return Response
     */
    public function notFound(Request $request): Response
    {
        try {
            if (ThemeService::has('index/404')) {
                $categories = Category::where('status', 1)
                    ->orderBy('sort', 'desc')
                    ->withCount(['articles' => function ($query) {
                        $query->visible();
                    }])
                    ->get();
                $categoryTree = $this->buildCategoryTree($categories);
                $tags = Tag::visible()
                    ->orderBy('sort', 'desc')
                    ->get();
                Tag::applyContentCounts($tags);
                $resp = ThemeService::render('index/404', [
                    'themeBase' => ThemeService::base(),
                    'title' => '页面不存在',
                    'metaTitle' => '页面不存在',
                    'categories' => $categories,
                    'categoryTree' => $categoryTree,
                    'tags' => $tags,
                    'params' => [],
                ]);
                return $resp->withStatus(404, 'Not Found');
            }
        } catch (\Throwable $e) {
            // 主题模板出错时退回纯文本，避免 404 页面再触发 500
        }
        return response('404 Not Found', 404);
    }

    /**
     * 构建分类树
     * @param $categories
     * @param int $parentId
     * @return array
     */
    protected function buildCategoryTree($categories, $parentId = 0)
    {
        $tree = [];
        foreach ($categories as $category) {
            if ($category->parent_id == $parentId) {
                $children = $this->buildCategoryTree($categories, $category->id);
                $item = $category->toArray();
                $item['link'] = $category->link();
                $item['route_key'] = $category->routeKey();
                if ($children) {
                    $item['children'] = $children;
                }
                $tree[] = $item;
            }
        }
        return $tree;
    }
}

