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
     * Generic article list (all behavior controlled via parameters).
     * Supported params: category_id, tag_id, keyword, is_top, is_recommend, status, page, limit
     * @param Request $request
     * @return Response
     */
    public function list(Request $request): Response
    {
        // Search always uses the clean URL /search/{keyword}/: the ?keyword= form 301 redirects there.
        $keyword = trim((string) $request->get('keyword', ''));
        if ($keyword !== '') {
            $page = (int) $request->get('page', 1);
            return redirect(
                $this->frontBase() . '/search/' . rawurlencode($keyword) . '/' . ($page > 1 ? 'page/' . $page . '/' : ''),
                301
            );
        }

        // When the home page is served at the root domain, /app/toolcms/list is unified to / (pagination moves to /page/{num}/).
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
     * Home page pagination /page/{page}/ (used when the home page is served at the root domain).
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
        // Canonicalize /page/1/ to /
        if ($pageNum === 1 && config('plugin.toolcms.routing.enable_301', true)) {
            return redirect('/', 301);
        }
        return $this->renderList($request, null, null, $pageNum);
    }

    /**
     * Tag page /{tag-prefix}/{tag-slug}/
     * @param Request $request
     * @param string $tagSlug
     * @return Response
     */
    public function tag(Request $request, string $tagSlug): Response
    {
        return $this->doTag($request, $tagSlug, null);
    }

    /**
     * Tag pagination /{tag-prefix}/{tag-slug}/page/{page}/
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
     * Render the tag page (pagination params come from the route, avoiding optional params affecting controller injection).
     */
    private function doTag(Request $request, string $tagSlug, ?string $page): Response
    {
        $key = trim(urldecode($tagSlug));
        $mode = (string) config('plugin.toolcms.routing.tag_key', 'slug');
        $tag = $this->findTag($key, $mode);
        if (!$tag) {
            return $this->notFound($request);
        }
        // renderPathPage 301-redirects non-canonical URLs to $tag->link().
        return $this->renderPathPage($request, $tag->link(), $page, null, $tag);
    }

    /**
     * Look up a tag according to the mode specified by tag_key.
     * @param string $key Tag segment in the route (slug / ID / name).
     * @param string $mode routing.tag_key: slug | id | name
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
     * Canonicalize category/tag page URLs: pagination always uses /page/{num}/; both ?page= and a missing trailing slash 301 redirect there.
     * @param Request $request
     * @param string $baseLink Canonical URL of the category or tag (ending with /).
     * @param string|null $page Page number from the route.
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
     * Category page /{category-slug}/
     * @param Request $request
     * @param string $catSlug
     * @return Response
     */
    public function category(Request $request, string $catSlug): Response
    {
        return $this->doCategory($request, $catSlug, null);
    }

    /**
     * Category pagination /{category-slug}/page/{page}/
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
     * Render the category page (pagination params come from the route, avoiding optional params affecting controller injection).
     */
    private function doCategory(Request $request, string $catSlug, ?string $page): Response
    {
        $key = trim(urldecode($catSlug));
        $mode = (string) config('plugin.toolcms.routing.category_key', 'slug');
        $category = $this->findCategory($key, $mode);
        if (!$category) {
            return $this->notFound($request);
        }
        // renderPathPage 301-redirects non-canonical URLs to $category->link().
        // When a category is bound to an external domain/URL, do not force a redirect based on the current request path, avoiding cross-domain 301 loops.
        return $this->renderPathPage($request, $category->link(), $page, $category, null, ContentBinding::hasDomain($category->domain));
    }

    /**
     * Look up a category according to the mode specified by category_key.
     * @param string $key Category segment in the route (slug / ID).
     * @param string $mode routing.category_key: slug | id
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
     * Article detail under a category /{category-path}/{article-slug}.html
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
     * Find content by slug; when a model is passed, search only that model, otherwise default to the article model.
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
     * When a direct detail URL carries no model, look up the slug across enabled models in order.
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
     * Render the list (shared by category pages and parameter pages).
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
            // Site-wide search spans all enabled models; the home page aggregates by home_models, computing per-model hit counts first, then slicing in model order.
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

            // TOOLCMS plugin extension: list queries and pagination URLs can be filtered/rewritten here before output (filter plugins, region plugins, etc.).
            $query = Hook::filter('toolcms.front.list.query', $query, $request, $categoryId, $tagId);

            $articles = $query->orderBy('is_top', 'desc')
                ->orderBy('id', 'desc')
                ->with('category')
                ->paginate($limit, ['*'], 'page', $page);
            $articleTotal = $articles->total();
        }

        // Resolve the cover for each article: article thumbnail > first image in the article body > category thumbnail; empty when none exists (no image shown on the front end).
        $this->decorateArticles($articles);

        if ($keyword !== '') {
            // Search results pagination: /search/{keyword}/page/{page}/ (with the /app/toolcms prefix in app mode).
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

        // Plugins append pagination URLs (e.g. filter/region params) so paging does not drop conditions.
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
        // Category switching on list pages: category pages show sibling categories; other list pages show top-level categories.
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

        // Automate page titles and sidebar hints.
        $title = '文章列表';
        $metaTitle = '';
        $sidebarTitle = '筛选条件';
        $sidebarContent = [];
        $category = null;
        $categoryCover = null;
        $tag = null;
        // Normalize dynamic fields for list pages: title / summary / avatar or thumbnail / count / breadcrumb; list.php no longer branches by page type.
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
            // Category cover: category thumbnail first; when the category has no image, fall back to images of articles under it (article thumbnail or first body image); show none when all are missing.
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

        // Only the home page (including the root-domain home) uses the hero layout; every other page uses the row-based list.
        $currentPath = '/' . trim((string) $request->path(), '/');
        $isHome = !$categoryId && !$tagId && $keyword === ''
            && in_array($currentPath, ['/', '/app/toolcms'], true);
        // Site-group directory mode: /prefix/ and /prefix/app/toolcms/ also count as sub-site home pages.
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
        // When a category is bound to a domain, canonical points to the absolute URL under that bound domain.
        $canonical = null;
        if ($activeCategory && ContentBinding::hasDomain($activeCategory->domain)) {
            $canonical = $activeCategory->link();
            if ($page > 1) {
                $canonical = rtrim($canonical, '/') . '/page/' . $page . '/';
            }
        }
        // The theme engine is determined by theme.php's engine: Blade themes use view(); Smarty-syntax themes use SmartyTemplate.
        // toolcms.front.list.data: plugins may append/modify template variables before rendering (e.g. sidebar widgets, ad slots).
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
        // The home page uses index/index, list pages use index/list; the content theme can swap templates within the current theme or switch to another installed theme.
        return ThemeService::render($template, $data, $renderTheme);
    }

    /**
     * Batch fill article covers: thumbnail > first image in body > category thumbnail.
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
     * Extract the URL of the first image from Markdown/HTML content.
     * @param string|null $content
     * @return string|null
     */
    protected function extractFirstImage(?string $content): ?string
    {
        if (!$content) {
            return null;
        }
        // Markdown image: ![alt](url "title")
        if (preg_match('/!\[[^\]]*\]\(\s*(\S+?)\s*(\s+"[^"]*")?\)/', $content, $matches)) {
            return $matches[1];
        }
        // HTML image: <img src="url">
        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $matches)) {
            return $matches[1];
        }
        return null;
    }

    /**
     * Article detail.
     * @param Request $request
     * @param string $key Article slug, may include a suffix.
     * @return Response
     */
    public function detail(Request $request, string $key, ?ContentRecord $article = null): Response
    {
        $rawKey = (string) $key;
        // Route params may be URL-encoded; decode first (no side effect on already-decoded strings).
        $rawKey = urldecode($rawKey);
        $suffix = (string) config('plugin.toolcms.routing.article_suffix', '.html');
        $clean = $suffix !== '' && substr($rawKey, -strlen($suffix)) === $suffix ? substr($rawKey, 0, -strlen($suffix)) : $rawKey;

        // Exact match by slug; the category route already provides the model context.
        if ($article === null) {
            $article = $this->findArticleAcrossModels($clean);
        }

        if (!$article) {
            return $this->notFound($request);
        }
        $modelKey = $article->modelKey() ?: ModelService::DEFAULT_KEY;
        // The theme comment form can be reused directly; avoid mixing article_id across multiple models.
        $article->setAttribute('model_key', $modelKey);

        // The front end shows only enabled tags; hidden tags are not displayed.
        $article->setRelation('tags', $article->tags()->where('status', 1)->get());

        // Canonical URL (/{category-slug}/{article-slug}.html); other forms 301 redirect here (the redirect can be disabled in the admin).
        // Skip path redirects when the article or its category is bound to a domain, avoiding cross-domain 301 loops.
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

        // Check whether the user has favorited this article.
        $article->is_favorite = false;
        if (session('user') && class_exists('\plugin\toolcms\app\model\UserLike')) {
            $article->is_favorite = \plugin\toolcms\app\model\UserLike::where('user_id', session('user.id'))
                ->where('model_key', $modelKey)
                ->where('article_id', $id)
                ->exists();
        }

        // Increment the view count.
        $article->increment('views');

        // Record the user's browsing history.
        if (session('user')) {
            UserHistory::updateOrCreate(
                ['user_id' => session('user.id'), 'model_key' => $modelKey, 'article_id' => $id],
                ['updated_at' => date('Y-m-d H:i:s')]
            );
        }

        // Fetch related articles: prefer 6 random posts sharing tags; fill the remainder with random posts from the same category.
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

        // Latest published: keep the same 9 most recent items as the original detail sidebar.
        $latestArticles = $article->newQuery()->visible()
            ->with('category')
            ->orderBy('id', 'desc')
            ->limit(9)
            ->get();
        $this->decorateArticles($latestArticles);

        // Previous / next article: adjacent by id within the same category (larger id = newer).
        $siblingBase = $article->newQuery()->visible();
        if ((int) $article->category_id > 0) {
            $siblingBase->where('category_id', $article->category_id);
        }
        $prevArticle = (clone $siblingBase)->where('id', '<', $id)->orderBy('id', 'desc')->first();
        $nextArticle = (clone $siblingBase)->where('id', '>', $id)->orderBy('id', 'asc')->first();

        // Get the category list and count articles for each category.
        $categories = ContentCategory::forModel($modelKey)->newQuery()->where('status', 1)
            ->orderBy('sort', 'desc')
            ->withCount(['articles' => function ($query) {
                $query->visible();
            }])
            ->get();
        $categoryTree = $this->buildCategoryTree($categories);
        // The detail sidebar "category" block shows sibling categories like the original, not the whole tree.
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

        // Get the tag list and count articles for each tag.
        $tags = Tag::visible()
            ->orderBy('sort', 'desc')
            ->get();
        Tag::applyContentCounts($tags);

        // Get article comments (adjust as needed if the comment feature is enabled).
        $comments = Comment::where('article_id', $id)
            ->where('model_key', $modelKey)
            ->where('status', 1)
            ->where('parent_id', 0)
            ->with(['replies'])
            ->orderBy('id', 'desc')
            ->get();
        // Fetch all comment IDs liked by the current user for this article.
        $liked_comments = \plugin\toolcms\app\model\CommentLike::where('user_id', session('user.id'))
            ->where('article_id', $id)
            ->pluck('comment_id')
            ->toArray();
        // dump($liked_comments);
        // Author page links always use the username; fall back to the user ID when no username exists.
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
        // toolcms.front.detail.data: plugins may modify article page variables before rendering (e.g. append related posts or a copyright notice).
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
        // Flat themes use article.php; older themes without that template keep using index/detail.
        return ThemeService::render($template, $data, $renderTheme);
    }

    /**
     * Single page detail (About Us, Contact, etc.).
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

        // Canonical URL: root-domain mode /alias.html; app mode /app/toolcms/alias.html.
        // Skip path redirects when a domain is bound, avoiding cross-domain 301 loops.
        $boundDomain = ContentBinding::hasDomain($page->domain);
        $canonical = $page->link();
        $currentPath = '/' . ltrim((string) $request->path(), '/');
        if (!$boundDomain && config('plugin.toolcms.routing.enable_301', true) && urldecode($currentPath) !== urldecode($canonical)) {
            return redirect($canonical, 301);
        }

        $id = (int) $page->id;
        $pageFields = FieldService::values('page', $id);

        // Front-end custom fields: image/file fields output HTML; the rest output plain text with mapped option labels.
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

        // "Popular articles" block in the single-page sidebar.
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
     * Search form entry /search?keyword=xxx: redirect to the canonical /search/{keyword}/.
     * This lets the search box in templates keep using a plain GET form without JS.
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
     * Search results page /search/{keyword}/
     * @param Request $request
     * @param string $keyword
     * @return Response
     */
    public function search(Request $request, string $keyword): Response
    {
        return $this->doSearch($request, $keyword, null);
    }

    /**
     * Search results pagination /search/{keyword}/page/{page}/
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
     * Render the search page: canonicalize the URL and delegate to renderList (shares list.php with category/tag/author pages).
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
     * Author page /author/{username}/
     * @param Request $request
     * @param string $authorKey
     * @return Response
     */
    public function author(Request $request, string $author): Response
    {
        return $this->doAuthor($request, $author, null);
    }

    /**
     * Author pagination /author/{username}/page/{page}/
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
     * Render the author page: author profile plus the articles published by that author.
     */
    private function doAuthor(Request $request, string $authorKey, ?string $page): Response
    {
        $key = urldecode(trim($authorKey));
        if ($key === '') {
            return $this->notFound($request);
        }
        // The author primary key is the username.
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
        // Author page URLs always use the username; /author/{id}/ 301-redirects to the username URL.
        $canonical = $this->frontBase() . $authorPath . ($pageNum > 1 ? 'page/' . $pageNum . '/' : '');
        $current = '/' . ltrim((string) $request->path(), '/');
        if (urldecode($current) !== urldecode($canonical)) {
            return redirect($canonical, 301);
        }

        // Author pages share list.php with search/category/tag pages; the $list* variables distinguish them.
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
     * All-tags page /tags/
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
     * Front-end URL prefix: empty when the home page is served at the root domain, otherwise /app/toolcms.
     * @return string
     */
    protected function frontBase(): string
    {
        return config('plugin.toolcms.routing.home_mode', 'app') === 'root' ? '' : '/app/toolcms';
    }

    /**
     * Front-end 404: render the theme 404 template when available, otherwise return plain-text 404.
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
            // Fall back to plain text when a theme template fails, so a 404 page does not trigger a second 500.
        }
        return response('404 Not Found', 404);
    }

    /**
     * Build the category tree.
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

