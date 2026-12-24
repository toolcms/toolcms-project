# TOOLCMS 主题模板语法（Smarty 规范写法）

TOOLCMS 前台主题可以使用插件内置的 Smarty 兼容引擎。模板仍然是 `.php` 文件，但内容按 `{...}` 标签解析；主题在 `theme.php` 里用 `'engine' => 'smarty'` 声明。

- 引擎实现：`plugin/toolcms/app/service/SmartyTemplate.php`
- 完整手册与案例：[`Smarty.md`](./Smarty.md)
- 本文档只列**规范写法**；TOOLCMS 专属扩展统一放在最后，不混进标准语法。

## 目录结构

```
plugin/toolcms/themes/smarty-default/
├── theme.php               主题元信息（engine => smarty）
├── layout.php              页面骨架，页面输出作为 $content
├── nav.php                 {include file="nav"} 引入
├── footer.php
├── index/list.php          列表页
├── index/detail.php        文章详情
└── components/comment.php  评论，递归渲染回复
```

平铺主题也可以把所有模板放在主题根目录，例如 `smarty-license/` 的 `header.php`、`index.php`、`list.php`。页面统一用：

```smarty
{include file="header"}
...
{include file="footer"}
```

## 取值与输出

| 写法 | 说明 |
|---|---|
| `{$article.title}` | 逐级安全取值，数组、对象、`ArrayAccess` 都支持 |
| `{$article->title}` | 对象属性写法 |
| `{$article.category.name}` | 多级路径，中间缺失返回空，不报 warning |
| `{$article.tags[$key]}` | 下标取值 |
| `{$article.tags['name']}` | 字符串下标 |
| `{$title|escape}` | 过滤器 |
| `{$paginator}` | 输出分页器；不要再使用旧的 `{pagelist}` |

模板默认不自动转义。输出用户内容时按场景加 `|escape`，或用 `{text()}` / `{esc()}`；正文 HTML 用 `{raw()}`。

### `$smarty` 变量

| 写法 | 说明 |
|---|---|
| `{$smarty.now}` | 当前时间戳 |
| `{$smarty.get.q}` / `{$smarty.post.q}` / `{$smarty.request.q}` | GET / POST / REQUEST |
| `{$smarty.cookies.x}` / `{$smarty.session.x}` / `{$smarty.server.REQUEST_URI}` | COOKIE / SESSION / SERVER |
| `{$smarty.env.PATH}` | 环境变量 |
| `{$smarty.const.PHP_VERSION}` | 常量 |
| `{$smarty.template}` | 当前模板名 |
| `{$smarty.capture.foo}` | `{capture name="foo"}` 的内容 |
| `{$smarty.foreach.rows.index}` | 命名 `{foreach ... name="rows"}` 的状态 |
| `{$smarty.section.i.index}` | `{section name="i"}` 的状态 |

## 条件

```smarty
{if $article.status === 1}
    已发布
{elseif $article.status === 0}
    草稿
{else}
    未知
{/if}
```

支持 Smarty 单词运算符：`eq`、`ne`、`neq`、`gt`、`ge`、`gte`、`lt`、`le`、`lte`、`and`、`or`、`not`、`mod`。

```smarty
{if $article.views gt 1000}热门{/if}
{if $user.role eq 'admin' and $user.status eq 'active'}管理员{/if}
{if $item@iteration is even}偶数行{/if}
{if $item@iteration is odd}奇数行{/if}
{if $item@iteration is div by 3}每三行{/if}
```

## 循环

### `{foreach}`

```smarty
{foreach $articles as $item}
    <li>
        <a href="{$item.link}">{$item.title|escape}</a>
    </li>
{foreachelse}
    <li>暂无文章</li>
{/foreach}
```

带键：

```smarty
{foreach $categoryOptions as $id => $name}
    <option value="{$id}">{$name|escape}</option>
{/foreach}
```

命名循环：

```smarty
{foreach $articles as $item name="rows"}
    <li>{$smarty.foreach.rows.iteration}/{$smarty.foreach.rows.total}</li>
{/foreach}
```

属性写法：

```smarty
{foreach from=$articles item=item key=k name=rows}
    <li>{$k}: {$item.title}</li>
{/foreach}
```

循环状态必须带循环变量名：

```smarty
{foreach $articles as $item}
    <li class="{if $item@first}first{/if}{if $item@last} last{/if}">
        {$item@iteration}. {$item.title}
    </li>
{/foreach}
```

可用属性：`$item@index`、`$item@iteration`、`$item@rownum`、`$item@first`、`$item@last`、`$item@key`、`$item@total`。不要再写裸 `@iteration`、`@first`。

### `{for}`

```smarty
{for $i=1 to 5}
    <span>{$i}</span>
{/for}

{for $i=1 to $total step 2}
    <span>{$i}</span>
{/for}
```

属性写法：

```smarty
{for start="1" end="10" step="2" name="i"}
    <span>{$i}</span>
{/for}
```

### `{section}`

```smarty
{section name=i loop=$items}
    <li>{$items[i].name}</li>
{/section}
```

属性：`name`、`loop`、`start`、`step`、`max`、`show`。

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

## 赋值与数组

```smarty
{assign var="total" value=$articles.total}
{assign var="pageTitle" value="文章列表"}
{assign "greeting" "Hello"}

{assign var="names" value=[]}
{foreach $articles as $item}
    {append var="names" value=$item.title}
{/foreach}

{append var="map" value=$item.title index=$item.id}
```

## 包含与宏

```smarty
{include file="header"}
{include file="components/card"}
{include file="nav" assign="navHtml"}
{include file="card" item=$article label="推荐"}
```

- `{include}` 是唯一规范的引入写法；`{file}`、`{loop}` 已移除。
- 子模板默认能读取父模板全部变量，额外属性会覆盖同名变量。
- `{include file="nav.php"}` 也可以，`.php` 后缀会被剥掉；模板统一按 `.php` 查找。

宏：

```smarty
{function name="card" item=$article showTag=true}
    <article class="card">
        <h3><a href="{$item.link}">{$item.title|escape}</a></h3>
        {if $showTag}<span>{$item.category.name|escape}</span>{/if}
    </article>
{/function}

{call name="card" item=$article}
{call name="card" item=$article showTag=false assign="cardHtml"}
```

宏只在定义它的模板文件内有效；递归调用用 `{call}`。

## 过滤器

```smarty
{$article.title|strip_tags|truncate:40|escape}
{$article.content|strip_tags|truncate:120:'...'}
{$price|number_format:2:'.':','}
{$time|date_format:'%Y-%m-%d'}
```

| 过滤器 | 说明 |
|---|---|
| `escape` / `esc` | HTML 转义；支持 `htmlall`、`url`、`urlpathinfo`、`javascript`、`quotes`、`hex`、`hexentity`、`mail` |
| `default` | 空值回退，按 `empty()` 语义 |
| `count` | 数组 / Countable 计数 |
| `nl2br` | 换行转 `<br>` |
| `truncate` | 按字符截断 |
| `upper` / `lower` / `capitalize` | 大小写 |
| `strip_tags` | 去标签 |
| `date_format` | 时间格式化，支持 strftime 风格 |
| `number_format` | 数字格式化 |
| `replace` / `regex_replace` | 字符串 / 正则替换 |
| `cat` / `indent` / `wordwrap` / `spacify` | 拼接 / 缩进 / 换行 / 字符间隔 |
| `count_characters` / `count_words` | 字符数 / 词数 |
| `unescape` / `urlencode` / `json_encode` | 反转义 / URL 编码 / JSON |
| `debug_print_var` | 调试输出 |

未知过滤器保持原值，不报错。

## 计算与表单辅助

```smarty
{counter name="row" start=1}
{counter name="row" print=false assign="n"}
{math equation="x + y*2" x=3 y=4}
{math equation="price * qty" price=$product.price qty=$qty format="%.2f" assign="total"}
{cycle values="odd,even"}
```

```smarty
{html_options options=$categoryOptions selected=$category.id name="category_id"}
{html_options values=$ids output=$names selected=$id}
{html_options options=$options selected=$selectedIds name="tags[]" multiple=true size=6}
{html_checkboxes name="tags[]" options=$tagOptions selected=$selectedTags separator="<br>"}
{html_radios name="status" options=$statusOptions selected=$article.status separator=" "}
```

## 原样输出与注释

```smarty
{literal}
<script>
    var tpl = '{$name}'; // 不会被解析
</script>
{/literal}

{strip}
<div><span>紧凑输出</span></div>
{/strip}

{* 编译时丢弃的注释 *}
```

## TOOLCMS 扩展

下面这些不是官方 Smarty 核心标签，是 TOOLCMS 为后台主题增加的便利写法。规范主题优先使用标准语法；确实需要时再用。

| 写法 | 说明 |
|---|---|
| `{php} ... {/php}` | 原样编译成 PHP 代码块，等价于 `<?php ... ?>` |
| `{text($content, 100)}` | 去标签 + 转义 + 截断 |
| `{esc($title)}` | HTML 转义 |
| `{raw($content)}` | 原样输出正文 HTML |
| `{asset('css/x.css')}` | 插件静态资源 URL |
| `{date('Y-m-d', $time)}` | 日期格式化，等价于 `{$time\|date_format:'%Y-%m-%d'}` |
| `{:func(...)}` | 白名单函数输出简写，例如 `{:date('Y-m-d')}` |
| `{switch $x} ... {case ...} ... {default} ... {/switch}` | 分支选择，`{case}` 间自动 `break` |

`{php}` 和 `<?php ?>` 会执行任意 PHP，只应在可信主题里使用。

## 已移除的非规范写法

| 旧写法 | 规范写法 |
|---|---|
| `{file header}` | `{include file="header"}` |
| `{loop $arr as $item}` | `{foreach $arr as $item}` |
| `{pagelist}` | `{$paginator}` |
| 裸 `@iteration` / `@first` / `@last` | `$item@iteration` / `$item@first` / `$item@last` |
| `{foreach}...{else}...{/foreach}` | `{foreach}...{foreachelse}...{/foreach}` |
| `{$.title}` | `{$site.meta.title}` |
| `{theme}` | `{$site.meta.theme}` |

这些旧标签已从 `SmartyTemplate.php` 移除，继续写会原样输出。

## 变量对照

| 变量 | 说明 |
|---|---|
| `$site` | 主题配置；`$site.brand`、`$site.meta.title`、`$site.meta.theme`、`$site.meta.template` |
| `$site.fields` | 后台全局字段 |
| `$user` | 当前登录用户，未登录为 `null` |
| `$categories` | 分类列表 |
| `$categoryTree` | 带 `children` 的分类树 |
| `$tags` | 标签列表 |
| `$title` | 列表页标题 |
| `$articles` | 文章列表 / 分页对象 |
| `$item` | `{foreach $articles as $item}` 里的文章 |
| `$category` | 当前分类，分类页有值 |
| `$categoryCover` | 当前分类封面 |
| `$paginator` | 分页器，`{$paginator}` 输出 |
| `$params` | 请求参数，如 `{$params.keyword}` |
| `$article` | 详情页文章 |
| `$relatedArticles` | 相关文章 |
| `$comments` | 评论，带 `replies` |
| `$liked_comments` | 当前用户点赞过的评论 ID |
| `$content` | `layout.php` 里的页面正文 |

## 编译缓存

- 编译产物：`runtime/toolcms/template/{主题}/{模板名}.php`
- 模板 mtime 变化自动重编译；改 `SmartyTemplate.php` 需要递增 `VERSION` 并重启 Webman
- 强制全部重编译：删除 `runtime/toolcms/template` 目录
