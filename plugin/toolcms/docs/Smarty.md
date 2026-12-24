# TOOLCMS Smarty 模板引擎手册

TOOLCMS 前台主题可以使用插件内置的 Smarty 兼容引擎，不依赖 `smarty/smarty` 扩展包。模板仍然是 `.php` 文件，但内容按 `{...}` 标签解析，编译后写入 `runtime/toolcms/template/{主题}/` 再执行。

- 引擎实现：`plugin/toolcms/app/service/SmartyTemplate.php`
- 主题声明：主题目录的 `theme.php` 里写 `'engine' => 'smarty'`
- 语法速查：`plugin/toolcms/TEMPLATE-SYNTAX.md`
- 本手册：规范语法、完整示例、排错和迁移说明

> 模板由管理员维护，`{php}` 和 `<?php ?>` 会执行任意 PHP 代码，只应在可信主题里使用。

## 快速开始

主题目录声明使用 Smarty：

```php
// plugin/toolcms/themes/my-theme/theme.php
return [
    'name' => '我的主题',
    'engine' => 'smarty',
];
```

`layout.php` 是页面骨架，`$content` 是具体页面渲染后的 HTML：

```smarty
<!-- plugin/toolcms/themes/my-theme/layout.php -->
<!DOCTYPE html>
<html lang="zh-Hans">
<head>
    <meta charset="UTF-8">
    <title>{$site.meta.title|escape}</title>
    <link rel="stylesheet" href="{asset('css/theme.css')}">
</head>
<body>
    {include file="header"}
    <main>{$content}</main>
    {include file="footer"}
</body>
</html>
```

列表页：

```smarty
<!-- plugin/toolcms/themes/my-theme/index/list.php -->
<h1>{$title|escape}</h1>
{foreach $articles as $item}
    <article>
        <h2><a href="{$item.link}">{$item.title|escape}</a></h2>
        <p>{$item.summary|default:'暂无摘要'}</p>
    </article>
{foreachelse}
    <p>暂无文章。</p>
{/foreach}
<div class="pager">{$paginator}</div>
```

页面模板不需要自己写 `<html>`，`layout.php` 会自动套上。

## 规范写法清单

- 引入片段只用 `{include file="..."}`，不要用 `{file ...}`。
- 循环只用 `{foreach}`，空集合用 `{foreachelse}`；不要用 `{loop}`，也不要在 `{foreach}` 里写 `{else}`。
- 循环状态必须带循环变量：`$item@iteration`、`$item@first`、`$item@last`；不要写裸 `@iteration`。
- 分页器直接输出 `{$paginator}`，不要用 `{pagelist}`。
- 当前主题用 `{$site.meta.theme}`，当前模板用 `{$site.meta.template}` 或 `{$smarty.template}`。
- 站点头信息用 `{$site.meta.title}`，不要用旧简写 `{$.title}`。
- 日期优先用过滤器 `{$time|date_format:'%Y-%m-%d'}`；TOOLCMS 的 `{date(...)}` 属于扩展写法。
- 需要 HTML 转义时加 `|escape`；正文 HTML 用 `{raw()}`，纯文本摘要用 `{text()}`。

## 模板里常见的变量

| 变量 | 说明 |
|---|---|
| `$site` | 站点配置，常用 `$site.brand`、`$site.meta.title`、`$site.meta.theme` |
| `$article` | 文章详情页的当前文章对象 |
| `$articles` | 文章列表结果集，可包含分页器 |
| `$category` | 当前分类对象 |
| `$categories` | 分类列表 |
| `$categoryTree` | 带 `children` 的分类树 |
| `$comments` | 评论列表，评论可带 `replies` |
| `$relatedArticles` | 相关文章 |
| `$prevArticle` / `$nextArticle` | 上一篇 / 下一篇 |
| `$tags` | 标签列表 |
| `$paginator` | 分页器，用 `{$paginator}` 输出 |
| `$params` | 当前请求参数，常用 `$params.keyword` |
| `$content` | `layout.php` 里的页面正文 HTML |

控制器没传的变量会得到空数组或 `null`，模板里用 `{if $var}` 判断即可。

## 1. 变量输出

### 基本取值

```smarty
{$site.brand}
{$article.title}
{$article->title}
{$article.category.name}
{$article.tags[$key]}
{$article.tags['name']}
```

`$a.b` 是逐级安全取值：中间字段不存在时返回空，不报 warning。数组、对象、`ArrayAccess` 都支持；取不到属性时会尝试调用同名无参方法，所以 `{$article.link}` 等价于 `$article->link()`。

### 默认值

```smarty
{$article.summary|default:'暂无摘要'}
{$user.nickname ?? '匿名'}
{$article.cover|default:$categoryCover}
```

`|default` 按 `empty()` 语义判断，`0`、`''`、`null`、`[]` 都会回退；`??` 只判断 `null`。

### `$smarty` 变量

```smarty
{$smarty.now|date_format:'%Y-%m-%d'}
{$smarty.get.keyword}
{$smarty.post.email}
{$smarty.request.page}
{$smarty.cookies.theme}
{$smarty.session.user.id}
{$smarty.server.REQUEST_URI}
{$smarty.env.PATH}
{$smarty.const.PHP_VERSION}
{$smarty.template}
{$smarty.capture.sidebar}
```

### 循环状态

```smarty
{foreach $articles as $item}
    <li class="{if $item@first}first{/if}{if $item@last} last{/if}">
        {$item@iteration}. {$item.title}
    </li>
{/foreach}
```

可用属性：`$item@index`、`$item@iteration`、`$item@rownum`、`$item@first`、`$item@last`、`$item@key`、`$item@total`。

命名循环：

```smarty
{foreach $articles as $item name="rows"}
    {if $smarty.foreach.rows.first}第一行{/if}
    {$smarty.foreach.rows.iteration}/{$smarty.foreach.rows.total}
{/foreach}
```

### 输出不自动转义

和 Smarty 早期版本一致，`{$title}` 默认原样输出，不自动转义。Smarty 3.1.31 以后官方默认开启自动转义，从官方 Smarty 迁移过来时尤其要注意。输出用户内容时按场景加 `|escape`，或使用 `{text()}` / `{esc()}`：

```smarty
<h1>{$article.title|escape}</h1>
<div class="content">{raw($article.content)}</div>
<p>{text($comment.content, 200)}</p>
<input value="{$article.title|escape}">
```

## 2. 条件判断

### 基本写法

```smarty
{if $article.status === 1}
    已发布
{elseif $article.status === 0}
    草稿
{else}
    已删除
{/if}
```

### Smarty 单词运算符

支持 `eq`、`ne`、`neq`、`gt`、`ge`、`gte`、`lt`、`le`、`lte`、`and`、`or`、`not`、`mod`：

```smarty
{if $article.views gt 1000}热门{/if}
{if $user.role eq 'admin' and $user.status eq 'active'}管理员{/if}
{if $item@iteration mod 2 eq 0}偶数行{/if}
```

### 奇偶与整除

```smarty
{if $item@iteration is even}偶数行{/if}
{if $item@iteration is odd}奇数行{/if}
{if $item@iteration is div by 3}每三行{/if}
{if $item@iteration is not div by 3}非三的倍数{/if}
```

### 常用判断

```smarty
{if isset($article.cover)}
    <img src="{$article.cover}" alt="{$article.title|escape}">
{/if}

{if empty($relatedArticles)}
    <p>暂无相关文章</p>
{/if}

{if $articles.total > 0}
    <span>共 {$articles.total} 篇</span>
{/if}
```

### 分支选择

官方 Smarty 核心没有 `{switch}`，TOOLCMS 作为扩展支持：

```smarty
{switch $article.status}
{case 1}
    <span class="badge">已发布</span>
{/case}
{case 0}
    <span class="badge">草稿</span>
{/case}
{default}
    <span class="badge">未知</span>
{/default}
{/switch}
```

`{case}` 之间会自动 `break`，不会穿透到下一个分支。也可以省略 `{/case}`：

```smarty
{switch $role}
{case 'admin'}管理员
{case 'editor'}编辑
{default}访客
{/switch}
```

规范主题如果不需要多分支表，优先用 `{if}` / `{elseif}`。

## 3. 循环

### `{foreach}`

```smarty
{foreach $articles as $item}
    <article>
        <h2><a href="{$item.link}">{$item.title|escape}</a></h2>
        <p>{$item.summary|default:'暂无摘要'}</p>
        <span>{$item.created_at|date_format:'%Y-%m-%d'}</span>
    </article>
{/foreach}
```

带键：

```smarty
{foreach $categoryOptions as $id => $name}
    <option value="{$id}">{$name|escape}</option>
{/foreach}
```

属性写法：

```smarty
{foreach from=$articles item=item key=k name=rows}
    <li>{$k}: {$item.title}</li>
{/foreach}
```

### 空集合分支

```smarty
{foreach $articles as $item}
    <li>{$item.title}</li>
{foreachelse}
    <li>暂无文章</li>
{/foreach}
```

`{foreachelse}` 是标准写法；`{foreach}` 里不再支持 `{else}`。

### `{for}`

官方写法：

```smarty
{for $i=1 to 5}
    <span>{$i}</span>
{/for}

{for $i=1 to $total step 2}
    <span>{$i}</span>
{/for}
```

属性写法，适合从后台配置读取起止值：

```smarty
{for start="1" end="10" step="2" name="i"}
    <span>{$i}</span>
{/for}
```

起止值可以是变量：

```smarty
{for start=$startPage end=$endPage name="p"}
    <a href="/list/{$p}/">{$p}</a>
{/for}
```

倒序时省略 `step` 会自动按 `-1` 递减：

```smarty
{for $i=5 to 1}
    <span>{$i}</span>
{/for}
```

### `{section}`

```smarty
{section name=i loop=$items}
    <li>{$items[i].name}</li>
{/section}
```

属性：`name`、`loop`、`start`、`step`、`max`、`show`。`$items[i]` 里的 `i` 会被当作 section 当前下标。

### `{while}`

```smarty
{assign var="n" value=1}
{while $n <= 5}
    <span>{$n}</span>
    {assign var="n" value=$n+1}
{/while}
```

### 跳出与继续

```smarty
{foreach $articles as $item}
    {if $item.status ne 1}{continue}{/if}
    {if $item@iteration > 10}{break}{/if}
    <li>{$item.title}</li>
{/foreach}
```

## 4. 赋值、数组与计算

### `{assign}`

```smarty
{assign var="total" value=$articles.total}
{assign var="pageTitle" value="文章列表"}
{assign "greeting" "Hello"}
```

全局变量：

```smarty
{assign var="footerText" value="版权所有" scope="global"}
```

### `{append}`

```smarty
{assign var="names" value=[]}
{foreach $articles as $item}
    {append var="names" value=$item.title}
{/foreach}

{foreach $names as $name}
    <span>{$name}</span>
{/foreach}
```

按指定键写入：

```smarty
{append var="map" value=$item.title index=$item.id}
```

### `{capture}`

```smarty
{capture name="sidebar"}
    <aside>
        {foreach $articles as $item}
            <a href="{$item.link}">{$item.title}</a>
        {/foreach}
    </aside>
{/capture}

<!-- 后面复用 -->
{$smarty.capture.sidebar}
```

`capture` 同时会生成同名变量 `$sidebar`，但只在当前模板文件内有效。

### `{counter}`

```smarty
{foreach $articles as $item}
    <li>
        {counter name="row" start=1}. {$item.title}
    </li>
{/foreach}
```

首次输出 `start`，之后每次自动加 1。常用参数：

```smarty
{counter name="row" start=10 direction="down"}
{counter name="row" print=false assign="n"}
```

### `{math}`

```smarty
{math equation="x + y*2" x=3 y=4}
{math equation="price * qty" price=$product.price qty=$qty format="%.2f"}
{math equation="(a + b) / 2" a=10 b=20 assign="avg"}
{$avg}
```

`equation` 只做数字四则运算和括号，不支持函数调用。

### `{cycle}`

```smarty
{foreach $articles as $item}
    <li class="{cycle values='odd,even'}">{$item.title}</li>
{/foreach}
```

多个独立计数器：

```smarty
{cycle values='red,green,blue' name="color"}
{cycle values='odd,even' name="row"}
```

## 5. 包含与模板宏

### `{include}`

```smarty
{include file="header"}
{include file="components/card"}
{include file="nav" assign="navHtml"}
{$navHtml}
```

额外属性会作为变量传进子模板：

```smarty
{include file="components/card" item=$article label="推荐"}
```

子模板里可直接使用：

```smarty
<!-- components/card.php -->
<article class="card">
    <h3>{$label}: {$item.title}</h3>
</article>
```

子模板默认能读取父模板的全部变量；额外属性会覆盖同名变量。

`{include file="nav"}` 按 `.php` 查找；写 `{include file="nav.php"}` 也可以，扩展名会被剥掉。找不到相对路径时回退到主题根目录同名模板。

### `{function}` / `{call}` 宏

定义：

```smarty
{function name="card" item=$article showTag=true}
    <article class="card">
        <h3><a href="{$item.link}">{$item.title|escape}</a></h3>
        <p>{$item.summary|default:'暂无摘要'}</p>
        {if $showTag}
            <span>{$item.category.name|escape}</span>
        {/if}
    </article>
{/function}
```

调用：

```smarty
{foreach $articles as $item}
    {call name="card" item=$item}
{/foreach}
```

关闭标签并取回结果：

```smarty
{call name="card" item=$article showTag=false assign="cardHtml"}
<div class="single">{$cardHtml}</div>
```

递归宏（评论、栏目树都适用）：

```smarty
{function name="comment" item=$comment}
    <div class="comment">
        <b>{$item.user.nickname ?? '匿名'}</b>
        <span>{$item.created_at|date_format:'%Y-%m-%d %H:%M'}</span>
        <p>{text($item.content, 0)}</p>

        {if $item.replies.count > 0}
            {foreach $item.replies as $reply}
                {call name="comment" item=$reply}
            {/foreach}
        {/if}
    </div>
{/function}

{foreach $comments as $comment}
    {call name="comment" item=$comment}
{/foreach}
```

宏只在定义它的模板文件内有效；支持默认参数、递归调用和 `assign`。

## 6. 函数

### 白名单原生函数

`count`、`number_format`、`mb_substr`、`mb_strlen`、`strlen`、`implode`、`explode`、`trim`、`nl2br`、`htmlspecialchars`、`urlencode`、`rawurlencode`、`intval`、`floatval`、`round`、`floor`、`ceil`、`abs`、`max`、`min`、`json_decode`、`json_encode`、`in_array`、`str_replace`、`substr`、`strtolower`、`strtoupper`、`ucfirst`、`ucwords`、`sprintf`、`is_array`、`is_numeric`、`is_null`、`is_string`、`is_object`、`array_key_exists`、`array_slice`、`array_merge`、`array_values`、`array_keys`、`array_search`、`array_filter`、`array_map`、`range`、`str_contains`、`str_starts_with`、`str_ends_with`、`preg_match`、`preg_replace`、`strip_tags`、`htmlspecialchars_decode`、`html_entity_decode`、`base64_encode` 等。

```smarty
{mb_substr($article.title, 0, 20)}
{implode(',', array_values($article.tags))}
{number_format($article.views)}
{sprintf('%04d', $article.id)}
```

### TOOLCMS 函数扩展

这些是 TOOLCMS 注册的函数标签，方便主题开发，不属于官方 Smarty 核心：

```smarty
{text($article.content, 100)}
{esc($article.title)}
{raw($article.content)}
{asset('css/theme.css')}
{date('Y-m-d H:i', $article.created_at)}
{date('Y')}
```

- `text()`：去标签 + 转义 + 截断，适合标题、摘要、评论
- `esc()`：HTML 转义，适合属性
- `raw()`：原样输出，适合正文 HTML
- `asset()`：输出插件静态资源 URL
- `date()`：格式化时间，兼容时间戳、日期字符串、Carbon

标准写法也可以用过滤器替代 `date()`：

```smarty
{$article.created_at|date_format:'%Y-%m-%d %H:%M'}
```

### `{:函数(...)}` 简写

TOOLCMS 扩展，只对白名单函数生效：

```smarty
{:date('Y-m-d')}
{:strtoupper($article.title)}
{:number_format($article.views)}
```

## 7. 过滤器

过滤器用 `|` 串联，参数用 `:` 分隔：

```smarty
{$article.title|strip_tags|truncate:40|escape}
{$article.content|strip_tags|truncate:120:'...'}
{$price|number_format:2:'.':','}
```

### 过滤器清单

| 过滤器 | 示例 | 说明 |
|---|---|---|
| `escape` / `esc` | `{$title|escape}` | 默认 HTML 转义 |
| `escape:'htmlall'` | `{$text|escape:'htmlall'}` | 全部实体转义 |
| `escape:'url'` | `{$q|escape:'url'}` | URL 编码 |
| `escape:'urlpathinfo'` | `{$path|escape:'urlpathinfo'}` | 保留 `/` 的 URL 编码 |
| `escape:'javascript'` | `{$data|escape:'javascript'}` | JSON 编码 |
| `escape:'quotes'` | `{$text|escape:'quotes'}` | 转义引号 |
| `escape:'hex'` / `hexentity` | `{$text|escape:'hex'}` | 十六进制 / 实体 |
| `escape:'mail'` | `{$email|escape:'mail'}` | 邮箱符号混淆 |
| `default` | `{$title|default:'暂无'}` | 空值回退 |
| `count` | `{$list|count}` | 数组 / Countable 计数 |
| `nl2br` | `{$text|nl2br}` | 换行转 `<br>` |
| `truncate` | `{$text|truncate:80:'…'}` | 按字符截断 |
| `upper` / `lower` / `capitalize` | `{$title|upper}` | 大小写 |
| `strip_tags` | `{$html|strip_tags}` | 去标签 |
| `date_format` | `{$time|date_format:'%Y-%m-%d'}` | 时间格式化，支持 strftime 风格 |
| `number_format` | `{$num|number_format:2:'.':','}` | 数字格式化 |
| `replace` | `{$text|replace:'旧':'新'}` | 字符串替换 |
| `regex_replace` | `{$text|regex_replace:'/a/i':'b'}` | 正则替换 |
| `cat` | `{$text|cat:' 尾注'}` | 拼接 |
| `indent` | `{$text|indent:4}` | 每行缩进 |
| `count_characters` | `{$text|count_characters}` | 字符数 |
| `count_words` | `{$text|count_words}` | 单词数 |
| `wordwrap` | `{$text|wordwrap:40}` | 自动换行 |
| `spacify` | `{$text|spacify}` | 字符间加空格 |
| `unescape` | `{$text|unescape}` | 反转义 |
| `urlencode` | `{$q|urlencode}` | URL 编码 |
| `json_encode` | `{$data|json_encode}` | JSON 编码 |
| `debug_print_var` | `{$data|debug_print_var}` | 调试输出 |

未知过滤器不会报错，会保持原值；如果输出不符合预期，先检查过滤器拼写。

## 8. 表单辅助标签

### `{html_options}`

```smarty
{html_options options=$categoryOptions selected=$category.id name="category_id"}
```

输出：

```html
<select name="category_id">
  <option value="1">科技</option>
  <option value="2" selected>生活</option>
</select>
```

常用参数：

```smarty
{html_options options=$options selected=$selected name="category_id" class="form-select"}
{html_options options=$options selected=$selectedIds name="tags[]" multiple=true size=6}
{html_options values=$ids output=$names selected=$id}
```

控制器侧准备关联数组即可：

```php
$categoryOptions = [1 => '科技', 2 => '生活', 3 => '资讯'];
```

### `{html_checkboxes}`

```smarty
{html_checkboxes name="tags[]" options=$tagOptions selected=$selectedTags separator="<br>"}
```

### `{html_radios}`

```smarty
{html_radios name="status" options=$statusOptions selected=$article.status separator=" "}
```

`selected` 可以是单个值，也可以是数组。

## 9. 原样输出与 PHP

### `{literal}`

```smarty
{literal}
<script>
    var tpl = '{$name}'; // 这里的 {$name} 不会被解析
</script>
{/literal}
```

### `{strip}`

```smarty
{strip}
<div>
    <span>紧凑输出</span>
</div>
{/strip}
```

会压缩块内标签之间的空白。

### `{php}`

TOOLCMS 扩展；官方 Smarty 3 已移除 `{php}` 标签，这里保留为兼容和复杂逻辑出口：

```smarty
{php}
$total = 0;
foreach ($articles as $item) {
    $total += (int) $item->views;
}
echo $total;
{/php}
```

等价于原生：

```smarty
<?php echo $site['brand']; ?>
```

模板是管理员文件，等同于 Blade 的 `@php`，不要把它开放给不可信用户编辑。

### 注释

```smarty
{* 这一段不会输出 *}
```

## 10. 实战案例

### 案例 1：首页文章列表 + 分页

```smarty
<section class="article-list">
    {foreach $articles as $item}
        <article class="card">
            {if $item.cover}
                <a href="{$item.link}">
                    <img src="{$item.cover}" alt="{$item.title|escape}" loading="lazy">
                </a>
            {/if}
            <div class="card-body">
                <h2><a href="{$item.link}">{$item.title|escape}</a></h2>
                <p>{$item.summary|default:'暂无摘要'|truncate:80}</p>
                <div class="meta">
                    <span>{$item.category.name|escape}</span>
                    <span>{$item.created_at|date_format:'%Y-%m-%d'}</span>
                    <span>{$item.views} 阅读</span>
                </div>
            </div>
        </article>
    {foreachelse}
        <p class="empty">还没有文章。</p>
    {/foreach}
</section>

<div class="pager">{$paginator}</div>
```

### 案例 2：递归栏目导航

```smarty
{function name="navTree" items=$categoryTree level=1}
    <ul class="nav-level-{$level}">
        {foreach $items as $nav}
            <li class="{if $nav.children}has-children{/if}">
                <a href="{$nav.link}" title="{$nav.name|escape}">{$nav.name|escape}</a>
                {if $nav.children}
                    {call name="navTree" items=$nav.children level=$level+1}
                {/if}
            </li>
        {/foreach}
    </ul>
{/function}

<nav class="site-nav">
    {call name="navTree"}
</nav>
```

### 案例 3：文章详情 + 标签 + 相关文章

```smarty
<article class="detail">
    <h1>{$article.title|escape}</h1>
    <div class="meta">
        <span>{$article.category.name|escape}</span>
        <span>{$article.created_at|date_format:'%Y-%m-%d %H:%M'}</span>
        <span>{$article.views} 阅读</span>
    </div>

    <div class="content">{raw($article.content)}</div>

    {if $article.tags}
        <div class="tags">
            {foreach $article.tags as $tag}
                <a href="{$tag.link}">#{$tag.name|escape}</a>
            {/foreach}
        </div>
    {/if}
</article>

{if $relatedArticles}
<section class="related">
    <h3>相关文章</h3>
    <ul>
        {foreach $relatedArticles as $item}
            <li><a href="{$item.link}">{$item.title|escape}</a></li>
        {/foreach}
    </ul>
</section>
{/if}
```

### 案例 4：评论递归

```smarty
{function name="commentItem" item=$comment}
    <div class="comment" data-id="{$item.id}">
        <div class="who">
            <b>{$item.user.nickname ?? '匿名'}</b>
            <span>{$item.created_at|date_format:'%Y-%m-%d %H:%M'}</span>
        </div>
        <p>{text($item.content, 0)}</p>

        {if $item.replies.count > 0}
            <div class="replies">
                {foreach $item.replies as $reply}
                    {call name="commentItem" item=$reply}
                {/foreach}
            </div>
        {/if}
    </div>
{/function}

<section class="comments">
    <h3>评论</h3>
    {foreach $comments as $comment}
        {call name="commentItem" item=$comment}
    {foreachelse}
        <p>还没有评论。</p>
    {/foreach}
</section>
```

### 案例 5：搜索表单 + 分类下拉

```smarty
<form action="/search/" method="get" class="search-form">
    <input type="search" name="keyword" value="{$params.keyword|escape}" placeholder="搜索文章">

    {html_options options=$categoryOptions selected=$params.category_id name="category_id"}
    {html_options options=$sortOptions selected=$params.sort name="sort"}

    <button type="submit">搜索</button>
</form>
```

### 案例 6：侧栏热门文章 + 序数

```smarty
<aside class="hot-list">
    <h3>热门文章</h3>
    {foreach $hotArticles as $item}
        <a href="{$item.link}" class="hot-item">
            <span class="rank">{counter name="hot" start=1}</span>
            <span class="title">{$item.title|escape}</span>
            <span class="views">{$item.views}</span>
        </a>
    {/foreach}
</aside>
```

### 案例 7：斑马纹和奇偶样式

```smarty
{foreach $articles as $item}
    <div class="row {if $item@iteration is even}row-even{else}row-odd{/if}">
        <span>{$item@iteration}</span>
        <a href="{$item.link}">{$item.title|escape}</a>
    </div>
{/foreach}
```

### 案例 8：月份归档用 `{for}`

```smarty
{for $m=1 to 12}
    {math equation="(y * 100) + m" y=$year m=$m assign="ym"}
    <a href="/archive/{$ym}/">{$m} 月</a>
{/for}
```

### 案例 9：模板片段带参数

```smarty
<!-- components/button.php -->
<a class="btn {$class|default:'btn-default'}" href="{$href|default:'#'}">
    {$label|default:'按钮'}
</a>
```

```smarty
{include file="components/button" label="阅读全文" href=$item.link class="btn-primary"}
```

### 案例 10：捕获一段内容并复用

```smarty
{capture name="promo"}
    <div class="promo">
        <b>{$site.brand}</b>
        <span>{$site.slogan|default:'欢迎访问'}</span>
    </div>
{/capture}

<div class="top-area">{$smarty.capture.promo}</div>
<div class="bottom-area">{$smarty.capture.promo}</div>
```

`capture` 生成的变量只在当前模板文件内有效。需要跨页面或跨布局复用时，在控制器里准备好变量再传给模板。

### 案例 11：主题布局骨架

```smarty
<!-- layout.php -->
<!DOCTYPE html>
<html lang="zh-Hans">
<head>
    <meta charset="UTF-8">
    <title>{$site.meta.title|escape}</title>
    <link rel="stylesheet" href="{asset('css/theme.css')}">
</head>
<body>
    {include file="header"}
    <main>{$content}</main>
    {include file="footer"}
</body>
</html>
```

`$content` 是页面模板渲染后的 HTML，默认不转义。

## 11. 排错

| 现象 | 常见原因 | 处理 |
|---|---|---|
| 页面上直接出现 `{xxx}` 文本 | 标签拼错、不是已支持标签、函数不在白名单 | 对照本手册；复杂逻辑用 `{php}` |
| `{include}` 没有输出 | 文件名 / 目录不对，或没有 `.php` | 先确认 `themes/{主题}/{file}.php` 存在 |
| 变量输出为空 | 控制器没传该变量，或路径中间为空 | `{$var|debug_print_var}` 或 `{php}var_dump($var);{/php}` |
| `{for}` 不执行 | `start` / `end` 写成字符串且不是数字，或方向与 step 冲突 | 用 `to` 写法，或确认 start <= end |
| `{section}` 取不到值 | 循环变量不是数组，或 `$items[i]` 拼错 | 用 `{foreach}` 更直观 |
| 过滤器没有效果 | 过滤器名拼错，未知过滤器会保持原值 | 对照过滤器清单 |
| 修改模板不生效 | 缓存未过期 | 模板 mtime 会自动触发重编译；改引擎类需重启 Webman |
| `{php}` / PHP 代码不执行 | 写在 `{literal}` 里，或标签未闭合 | 检查 `{/php}` / `?>` |
| 输出被转义 / 不转义 | 本引擎默认不自动转义 | 需要转义加 `|escape`，需要 HTML 用 `{raw()}` |

查看编译结果：

```
runtime/toolcms/template/{主题}/{模板名}.php
```

如果模板报语法错误，先看这个编译文件对应的行，再回查模板标签。

## 12. 与官方 Smarty 的差异

已支持的标准能力：

`if/elseif/else`、`foreach/foreachelse`、`section/sectionelse`、`for`、`while`、`break/continue`、`is even/odd/div by`、`literal`、`strip`、`capture`、`assign`、`append`、`include`（含 `assign` 和额外参数）、`function/call` 宏、`cycle`、`counter`、`math`、`html_options`、`html_checkboxes`、`html_radios`、`ldelim/rdelim`、常用过滤器和 `$smarty` 变量。

TOOLCMS 扩展（非官方核心）：

`{php}`、`{switch/case/default}`、`{:func(...)}`、`{text}`、`{esc}`、`{raw}`、`{asset}`、`{date}`。

已移除的非规范写法：

| 旧写法 | 规范写法 |
|---|---|
| `{file header}` | `{include file="header"}` |
| `{loop $arr as $item}` | `{foreach $arr as $item}` |
| `{pagelist}` | `{$paginator}` |
| 裸 `@iteration` / `@first` / `@last` | `$item@iteration` / `$item@first` / `$item@last` |
| `{foreach}...{else}...{/foreach}` | `{foreach}...{foreachelse}...{/foreach}` |
| `{$.title}` | `{$site.meta.title}` |
| `{theme}` | `{$site.meta.theme}` |

暂未实现：

| 写法 | 替代方案 |
|---|---|
| `{block}` / `{extends}` 模板继承 | 用 TOOLCMS 的 `layout.php` + `{include}` |
| `{eval var=$tpl}` 动态求值 | 用 `{include}`、宏或 `{php}` |
| `{textformat}` 文本排版块 | 用 `indent` / `wordwrap` 过滤器 |
| `{html_select_date}` / `{html_select_time}` | 用 `{for}` 生成日期/时间下拉框 |
| `{fetch}` 远程抓取 | 在控制器取好数据再传给模板 |
| 自定义插件标签 `{myfunc}` | 白名单原生函数之外原样输出，或用 `{php}` |

另外：

- `$a.b` 是安全逐级取值，不会因为中间字段缺失报 warning。
- 输出默认不自动转义，和 Smarty 早期版本一致；Smarty 3.1.31+ 默认自动转义，迁移时要注意。
- `{function}` 宏只在定义它的模板文件内有效；`{include}` 进来的子模板是独立作用域。
- 模板编译缓存按源文件 mtime 自动失效；改 `SmartyTemplate.php` 的编译规则需要递增 `VERSION` 并重启 Webman。
- 未知标签原样输出，不会被删除，便于渐进迁移旧模板。
