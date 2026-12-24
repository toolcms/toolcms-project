# TOOLCMS 使用与开发手册

> 适用版本：TOOLCMS 1.x（Webman 插件形态）
> 本文按当前代码整理，重点说明「怎么用」「怎么开发主题」「怎么开发 TOOLCMS 插件」「哪些地方容易踩坑」。
> 旧文档 `DEVELOPMENT_GUIDE.md`、`TEMPLATE-SYNTAX.md` 里仍有 `layout.php`、`components/`、`index/` 等历史写法；当前主题以本文的平铺结构为准。

---

## 一、TOOLCMS 是什么

TOOLCMS 本身是 Webman 的一个插件，目录是：

```
plugin/toolcms/
```

TOOLCMS 是独立 CMS，代码以 `plugin/toolcms` 的形式放在 Webman 项目中，自带后台、用户体系、权限和插件体系，不依赖其他后台程序。它负责：

- 文章、分类、标签、评论、单页；
- 自定义字段与全局字段；
- 前台主题（Blade / Smarty 两套引擎）；
- TOOLCMS 专属插件系统；
- 后台菜单：工作台、内容管理、用户与权限、扩展管理、系统、插件配置；
- 前台路由：首页、列表、文章、标签、搜索、作者、404。

和 Webman 全局插件的区别：

| | Webman 插件 | TOOLCMS 插件 |
|---|---|---|
| 位置 | `plugin/{name}/` | `plugin/toolcms/plugins/{name}/` |
| 是否写 `config/plugin` | 是 | 否 |
| 生效范围 | 整个 Webman | 只对 TOOLCMS 前后台生效 |
| 生命周期 | Composer / Webman 插件目录 | TOOLCMS 后台「扩展管理 → 插件」 |
| 菜单 | 自己的控制台 | 业务页面和设置统一在「插件配置」，插件市场在「扩展管理」 |

所以可以一边用 TOOLCMS 做 CMS 核心，一边继续使用其它 Webman 插件，两者互不影响。

---

## 二、目录说明

```
plugin/toolcms/
├── api/                        供系统/安装器调用的 API
│   ├── Category.php
│   └── Install.php
├── app/
│   ├── admin/
│   │   ├── controller/         后台控制器
│   │   ├── service/            后台服务（FieldService、FieldType 等）
│   │   └── view/               后台 Blade 视图
│   ├── controller/             前台控制器
│   ├── model/                  数据模型
│   ├── service/                公共业务（Hook、SmartyTemplate、Route、Theme 等）
│   ├── middleware/             中间件
│   └── functions.php           辅助函数
├── config/
│   ├── menu.php                后台菜单
│   ├── route.php               路由
│   ├── view.php                Blade 视图配置
│   ├── themes.json              当前启用主题（运行时写入）
│   └── plugins.json            TOOLCMS 插件状态与设置（运行时写入）
├── themes/                      主题目录
│   ├── default/                Blade 主题
│   ├── nav/                    Blade 主题
│   ├── smarty-license/         Smarty 主题（平铺结构）
│   └── ...
├── plugins/                    TOOLCMS 专属插件
│   ├── seo_tools/
│   └── .trash/                 删除插件的回收站
├── public/                     静态资源、编辑器发布目录
├── install.sql                 安装建表
├── uninstall.sql               卸载删表
├── MANUAL.md                   本文
├── PLUGIN-SYSTEM.md            插件体系细节
├── TEMPLATE-SYNTAX.md          Smarty 语法细节（目录结构部分以本文为准）
└── readme.md
```

### 关键原则

1. **不要修改 Webman 框架核心文件**。功能以 TOOLCMS 插件或 TOOLCMS 主题实现。
2. **主题文件平铺**。不要在主题里再建 `layout.php`、`index/`、`components/` 这类目录。
3. **字段统一用 `$site`**。模板里不要写 `$meta`、`$page` 这类容易和单页混淆的变量。
4. **后台样式尽量用 Layui 原生组件**，表格化、简单大方；不要叠加大量自定义渐变、光晕、彩色按钮。

---

## 三、安装、卸载与升级

### 3.1 安装

TOOLCMS 作为 Webman 插件安装后，执行：

```
plugin/toolcms/install.sql
```

安装脚本会创建这些表：

- `toolcms_articles`
- `toolcms_article_tag`
- `toolcms_categories`
- `toolcms_tags`
- `toolcms_comments`
- `toolcms_comment_likes`
- `toolcms_user_likes`
- `toolcms_user_histories`
- `toolcms_fields`
- `toolcms_field_values`
- `toolcms_pages`

### 3.2 卸载

`plugin/toolcms/uninstall.sql` 必须与 `install.sql` 对齐，删表按表名字母顺序执行：

```
toolcms_article_tag
toolcms_articles
toolcms_categories
toolcms_comment_likes
toolcms_comments
toolcms_field_values
toolcms_fields
toolcms_pages
toolcms_roles
toolcms_tags
toolcms_user_histories
toolcms_user_likes
toolcms_user_roles
toolcms_users
```

### 3.3 升级注意

- 新增表、字段时，`install.sql` 和 `uninstall.sql` 要同时改。
- 已有站点升级不要直接重跑整个 `install.sql`；应写增量 SQL，或在后台执行对应字段/页面变更。
- 字段分组、批量复制字段**不新增数据库列**，分组信息保存在 `toolcms_fields.options` 的 JSON 里：

```json
{"group":"英文版"}
```

这样老站点不需要改表结构。

---

## 四、后台使用说明

后台入口是 TOOLCMS 自己的 `/app/toolcms/admin`，菜单结构：

| 菜单 | 用途 |
|---|---|
| 工作台 | 文章、评论、用户等统计 |
| 内容管理 | 默认文章模型的文章分类、文章、单页、标签、评论、附件 |
| 产品模型（按已启用模型自动生成） | 该模型的分类与内容，例如产品分类、产品内容 |
| 用户与权限 | 统一用户、角色权限 |
| 扩展管理 → 插件 | TOOLCMS 专属插件的上传、启用、停用、卸载、删除 |
| 扩展管理 → 插件市场 | 对接 workerman.net 官方市场，安装 Webman 应用插件 |
| 扩展管理 → 主题 | 扫描 `themes/`，启用/停用主题，编辑主题文案 |
| 系统 → 站点设置 | 首页、栏目前缀、标签、文章路径、后缀、规范地址跳转、栏目地址、前台注册 |
| 系统 → 系统清理 | 清理清单、按项勾选清理、未启用主题资源、外部免登录清理地址 |
| 系统 → 字段 | 各对象的自定义字段、原生表字段、批量复制、字段分组；全局字段也在这里维护 |
| 系统 → 模型管理 | 新建、编辑、停用内容模型，设置模型模板 |
| 插件配置 | 每个已启用插件一个分组，包含它的业务页面和设置页，例如站群管理、数据库管理 |

全局字段在「系统 → 字段 → 全局字段」维护，模板通过 `$site.fields.字段名` 读取。

### 站群管理：分类入口与城市、语言

入口：`插件配置 → 站群管理`。后台按职责拆成六个入口：`站点总览`、`新建与批量`、`城市分站`、`多语言站`、`内容分发`、`SEO 与模板`。通用站、城市站、语言站共用同一套站点模型，但新建和批量入口分开，避免混在一起。

- `站点总览`：查看全部站点，按通用站 / 城市站 / 语言站统计和筛选，再进入对应分类。
- `新建与批量`：只负责通用站点，包括单个新建、前缀规则批量、从样板站克隆。
- `城市分站`：只负责城市，包括行政区划一键搭建、按城市名批量、单个城市站、城市站列表。
- `多语言站`：只负责语言，包括新建语言站、语言分组与 hreflang；译文由外部流程导入，不使用站群内置翻译。
- `内容分发` 与 `SEO 与模板` 保持独立，跨类型通用。

旧的「城市与语言」入口已拆分，访问旧地址会自动跳到「城市分站」。

**城市分站**

- 批量格式：`城市名|标识|目录前缀|独立域名`，一行一个；目录和域名可留空，目录模式会自动生成 `city-xxx`。
- 入口支持目录、子域名或独立域名；每个城市站有独立 TDK，模板可用 `{city}`、`{site.city}`。
- 每个城市创建时自动生成独立根栏目，内容通过「归属城市」落到该城市根栏目，不会进入其它城市。
- 前台按当前入口过滤分类、搜索和详情；每个城市有独立 `sitemap.xml` 和 canonical。
- 批量 TDK 保存的是模板原文，`{city}` 会按城市动态渲染，不会在创建时写成静态字符串。
- 行政区划一键搭建：`城市分站 → 行政区划一键搭建`，内置 34 个省级、401 个地级市、3,218 个区县。可按层级筛选、复选框多选，也可在文本框输入多个名称、代码或 `省/市/区` 路径，一行一个或用逗号分隔；提交后一次创建多个城市站。区县站点标识自动带上级代码，例如 `city-hangzhou-xihu`，同名区县必须写路径或代码。行政区划和按城市名批量的单次上限分别为 `batch_limit`（最多 1000）和 200。

**多语言站**

- 从源站创建语言站，只复制栏目结构，不复制文章；推荐目录入口，例如 `/en/`。
- 每个语种是独立站点、独立栏目树、独立文章和独立 TDK，修改一个语种不会影响其它语种。
- 同组语言站自动输出站点级 hreflang，默认语言额外输出 `x-default`；栏目按栏目映射寻找对应版本。文章内容由外部流程填充，站群不推断文章级跨语种对应关系。
- 语言切换条优先停留在当前栏目的对应版本；文章没有跨语种映射时回退到语言首页。点击后写入 `sg_lang` cookie，访问主站根路径时按偏好 302 到上次选择的语言站。
- RTL 语种输出 `<html dir="rtl">` 和最小方向样式。
- 多语言站只负责搭建站点骨架：入口、语言代码、分组、栏目结构、TDK 与 hreflang。内容填充由你的外部流程负责，不在本插件内维护。
- 内容分发的目标站点完全以弹窗内勾选为准，默认不预选；至少勾选一个才能提交，未勾选站点不会参与分发。

- 内容分发会记录内容的 `model_key`；公共内容库新增/编辑时有「内容模型」下拉，只能分发到启用了该模型的站点。目标站点没有启用该模型时，分发会失败并写入失败原因。
- 站点表单的「内容范围」按模型分 Tab：每个模型单独启用、绑定根栏目/多栏目/全部栏目，并勾选是否进入首页聚合。分类页始终按当前模型独立，首页可以聚合多个模型。
- 站点可以只启用产品等非文章模型；克隆站点会按源站点已启用的模型复制对应栏目与内容，并写入模型绑定。
- 多语言站按模型复制栏目结构，语言切换优先按 `模型 + 栏目映射` 找对应版本。

**升级**

已部署的库执行 `plugin/toolcms/plugins/sitegroup/install.sql` 补齐新表，或打开一次「站点总览」触发增量迁移。站群结构升级锁文件是 `runtime/sitegroup-schema-v3.lock`。

### 4.1 全局字段

「全局字段」不是「首页字段」，而是**全站字段**。作用对象选「全局」：

- 字段名例如 `domain`、`brand`、`icp`、`phone`；
- 模板读取：`{$site.fields.domain}`、`{$site.fields.icp}`；
- `domain` 字段用于 canonical 与 `og:url`；
- 当前页面绝对地址用 `{$site.canonical}` 输出。

推荐在全局字段里维护：

| 字段标识 | 用途 |
|---|---|
| `domain` | 站点主域名，用于 canonical / og:url |
| `brand` | 站点名，模板里也可用主题 `theme.php` 的 `brand` |
| `icp` | 备案号 |
| `phone` | 联系电话 |
| `email` | 邮箱 |

> 模板里不要写 `{$site.domain}` 去取一个不存在的主题键。域名在全局字段里时，正确写法是 `{$site.fields.domain}`。`{$site.brand}` 来自 `themes/当前主题/theme.php` 的 `brand` 键。

### 4.2 字段管理与字段分组

字段管理页按作用对象切换：

```
全局 / 分类 / 文章 / 单页 / 标签 / 评论 / 用户 / 各模型内容 / 各模型分类
```

字段组标签在表格卡片顶部，不再放在页面顶部。默认组固定排第一；复制生成的字段只出现在复制时指定的组里，不再混进默认字段列表。只有一个字段组时不显示字段组标签。

每个对象下会列出两类字段：

| 来源 | 说明 | 能否编辑 | 能否删除 |
|---|---|---|---|
| 自定义 | 通过「新增字段」创建，存在 `toolcms_fields` | 是 | 是 |
| 表字段 | 对象数据表的原生列，如 `title`、`content`、`created_at` | 否 | 否 |

模型自己的内容/分类字段是真实数据库列：新增字段会执行 `ALTER TABLE ADD COLUMN`，复制字段同样建列，删除字段执行 `DROP COLUMN`。原生固定列（如 `title`、`content`）仍然只读，不能删。

表字段只用于查看和复制，例如把 `title` 复制成 `title_en`，避免手动新建。

#### 新增字段

字段编辑页包含：

- 作用对象；
- 字段名称（后台显示名）；
- 字段标识（模板调用的名字，只允许字母、数字、下划线）；
- 字段类型；
- **字段分组**：从当前对象已有分组中下拉选择；默认是「默认组」，需要新组时选择「+ 新建分组」再输入组名；
- 默认值、填写提示、必填、排序、状态；
- 类型专属配置（选项、列数、数值范围、扩展名、数据源等）。

#### 批量复制字段

1. 在字段列表勾选多个字段（自定义字段和表字段都可以勾选）；
2. 点「批量复制字段」；
3. 填写：
   - 字段后缀，例如 `_en`；
   - 新字段组，例如 `英文版`；
4. 系统会生成：
   - 字段标识：`原标识 + 后缀`，如 `title_en`；
   - 字段名称：`原名称（组名）`；
   - 分组：刚填的组名；
   - 类型、默认值、必填、排序等沿用原字段。

复制前会检查目标标识是否已存在。只要勾选的字段中有一个复制后会与现有字段同名，整批都不会创建，并提示“存在相同字段，无法复制”，不会把旧字段改到新分组。复制模型字段时会同时建立对应的真实数据库列。

#### 字段分组在内容页的效果

文章新增/编辑页现在是 Layui 标签页：

```
默认字段 | 默认组 | 英文版 | 日文版 | ...
```

- 「默认字段」是文章原生字段：标题、别名、分类、摘要、缩略图、正文、标签、SEO、排序、类型、置顶、推荐、状态；
- 后面每个标签对应一个字段组；
- 没有自定义字段时只显示「默认字段」；
- 分组字段的输入名仍然是 `f_字段标识`，提交时由 `ToolcmsFields.sync()` 统一收集。

分类、单页、标签、评论、用户等编辑页通过 `FieldService::renderForm()` 渲染；当存在多个字段组时，也会自动变成分组标签页。

### 4.3 分类管理

分类列表在分类名称前显示分类 ID，方便在模板、栏目地址、接口里直接使用。

分类字段包括：

- 名称、别名、父级、描述、缩略图、排序、状态、SEO；
- 自定义字段（按对象 `category`）。

### 4.4 多模型内容管理

默认模型固定为「文章」，继续使用 `toolcms_articles` / `toolcms_categories`，旧文章地址保持不变。需要产品、案例、下载等结构不同的内容时，在「系统设置 → 模型管理」新建模型：

- 每个模型有独立内容表和分类表，例如 `toolcms_products` / `toolcms_product_categories`；
- 内容 ID 和分类 ID 都在各自表里从 1 开始；
- 不同模型的分类别名全局唯一，因此内容 URL 不需要模型前缀；
- 模型内容字段在「系统 → 字段」里按 `模型名内容` / `模型名分类` 维护，新增字段直接建真实列；
- 后台左侧会自动出现独立的一级「<模型名>模型」，其下是「<模型名>分类」和「<模型名>内容」；
- 每个模型可单独设置列表模板、详情模板和分类模板，留空跟随主题默认。

内容保存时，固定字段写入模型内容表，模型自定义字段也写入同一张表的真实列，不再进入 `toolcms_field_values`。

主题模板不直接查询内容表，统一使用前台传入的 `$articles`、`$article`、`$categories` 和 `$models` / `$modelKey`，因此切换模型后无需改主题源码；模型自己的模板在模型管理里选择。

以下内容相关插件已按模型工作：

- 栏目、筛选、批量处理、MCP、REST API 提供模型参数或后台模型下拉，未传时默认「文章」；
- 站点地图遍历所有启用模型；
- 缩略图、远程图片保存按当前内容记录所在表回写；
- Schema 栏目映射按 `模型key:分类ID` 区分，旧文章映射继续使用纯数字分类 ID。

### 4.5 文章管理

文章编辑分「默认字段」和字段组标签页。保存时：

- 原生字段写入 `toolcms_articles`；
- 文章字段组里的模型字段写入 `toolcms_articles` 的真实列；
- 标签自动创建并按 `model_key` 关联；
- 触发 `toolcms.admin.article.saved` 钩子。

### 4.6 单页管理

单页用于「关于我们」「联系方式」「隐私政策」等固定页面。支持新增、编辑、删除、排序、状态、SEO 和自定义字段。

模板文件是 `page.php`，通过 `$page` 读取单页内容。

### 4.7 系统设置

系统设置里可以配置：

- 首页入口；
- 栏目前缀；
- 标签前缀；
- 标签地址；
- 文章路径（文章别名 + 后缀）；
- 规范地址跳转；
- **栏目地址**：可选「栏目 ID」或「栏目别名」。

站点设置只写路由与注册配置。缓存清理已拆到单独的「系统设置 → 系统清理」，不在这里执行。

注意：如果不启用「文章路径 / 文章别名.后缀」，文章前台访问会 404。栏目地址、标签地址、搜索地址也要和主题里的链接生成规则保持一致。

### 4.8 编辑器插件

1. 后台「扩展管理 → 插件」安装并启用 Markdown、KindEditor 或 TinyMCE；
2. 编辑器插件互斥：启用新的编辑器会自动停用旧的编辑器，并把新插件设为默认，不会同时启用两个；
3. 新增/编辑文章、单页时，内容区会自动换成当前启用的编辑器；Markdown 按 Markdown 原文保存，KindEditor / TinyMCE 按 HTML 保存；
4. 新增字段时，字段类型里会出现「富文本编辑器」，并可单独指定某个编辑器。

站点设置里不再单独提供「默认内容编辑器」下拉，避免和插件启停产生第二套状态；切换编辑器统一在「扩展管理 → 插件」里完成。

编辑器插件全部停用时，文章、单页退回普通文本域，不会因为配置里还写着某个编辑器而报错。字段类型里的「富文本编辑器」也会隐藏；已保存的编辑器字段会退回普通文本域，不会丢数据。

### 4.9 系统清理

缓存已拆成独立二级菜单「系统设置 → 系统清理」，不再放在站点设置里。页面按项目展示文件数、体积、路径和「可删除 / 使用中」状态，可逐项勾选，也可点「全选安全缓存」后一次清理。页面另有「清理空目录」，只扫描 `plugin/toolcms/public` 下不含任何文件的文件夹并删除；删除附件后也会自动执行同样的清理。清理缓存和清理空目录都要求角色拥有「管理权限 → 删除」；缺少权限时点击按钮会直接提示，不会先执行再报错。

**安全缓存（默认勾选，删除后自动重建）**

- `runtime/cache`：框架类索引缓存；
- `runtime/views`：Blade / ThinkPHP 编译视图；
- `runtime/optimized`：整页缓存；
- `runtime/tool_guoxue-cache`：国学插件的模板与数据缓存；
- `runtime/toolcms/template`：TOOLCMS 模板编译缓存；
- `runtime/plugin-market`：插件市场列表缓存；
- `runtime/tmp`：验证码等运行临时文件；
- `runtime/tool_guoxue-upload`：国学插件后台上传的分片临时文件，只清理 24 小时前的分片，正在进行的上传不会被删除；
- `public/upload/thumb`：thumb 插件按需生成的缩略图，删除后访问时自动重建；
- `public/editor/asset` 下未启用的编辑器资源：再次启用编辑器时自动重新发布；
- `public/themes` 下主题源目录已经不存在的孤立静态资源。

以上目录只在实际存在时才会出现在清理页。`runtime/tool_guoxue-cache`、`runtime/tool_guoxue-upload` 还要求 `plugin/tool_guoxue` 已安装且 `config/app.php` 中 `enable` 为 true；未安装、未启用或没有产生缓存/上传分片时都不会显示，不是 TOOLCMS 的固定清理项。

**未启用主题资源（默认不勾选）**

`public/themes` 是主题的静态资源，不是编译缓存。未启用主题的资源可以删除，但该主题仍处于安装状态；删除后再次启用前需要重新导入主题包，否则图片和 CSS 会缺失。当前启用主题的资源标为「使用中」，不允许删除。

**运行数据与日志（默认不勾选）**

`runtime/logs` 和 `runtime/backup` 删除后前后台仍能正常运行，但历史日志、数据库与站点备份不可恢复，所以单独成组并默认不勾选。需要保留排障线索或备份时不要勾选。

**永不删除**

`runtime/sessions`、`runtime/windows`、`runtime/toolcms/cache-token`、`runtime/api_article/history.json`、`runtime/sitegroup-schema-v2.lock`、`runtime/sitegroup-schema-v3.lock`、上传文件、任务数据、插件状态、编辑器发布锁，以及 `public/component`、`public/admin`、`public/css`、`public/js` 等后台运行依赖。`public/upload`、`public/user-assets` 属于用户数据，实际文件不会被删除；「清理空目录」只会在这些顶层目录及其子目录完全为空时移除文件夹，上传时会自动重建。唯一例外是 `public/upload/thumb`，它是由 thumb 插件生成的缩略图缓存。**不要直接删除整个 `runtime/` 或整个 `public/` 目录**。

如果手动清空整个 `runtime/`，运行中的进程不会自动重建 `runtime/sessions`，后台登录写会话会报 `Server internal error`，前台不写会话所以仍可能正常。此时重建 `runtime/sessions` 或重启服务即可；当前使用的会话处理器也会在每次写入前检查并补建该目录，重启后生效。

**外部免登录清理**

```text
https://你的域名/app/toolcms/cache/clear?token=令牌
```

同时支持 GET 与 POST，返回 JSON（`code`、`msg`、`files`、`size`）。外部地址只清理「安全缓存」，不会清理未启用主题资源，也不会清理正在使用的主题/编辑器。令牌保存在 `runtime/toolcms/cache-token`，不会进入配置源码；后台点「重置令牌」会立即换新，旧地址随即返回 403。令牌等同于清理权限，请勿公开分享。

### 4.10 菜单管理

「系统设置 → 菜单管理」用于调整左侧导航顺序。一级菜单和子菜单都可以上移、下移，保存后写入 `plugin/toolcms/config/menu_order.json`，不写数据库；删除该文件或点「恢复默认」即回到代码里的默认顺序。

顺序文件只记录菜单 key。后来新增、尚未登记到文件里的菜单会按原相对顺序排在后面，不会因为缺少记录而消失。保存和恢复默认要求角色同时拥有菜单权限「菜单管理」和管理权限「编辑」。保存后需要刷新整个后台页面，左侧导航才会按新顺序显示。

---

## 五、前台路由与页面

当前 TOOLCMS 前台常用地址：

| 页面 | 地址 |
|---|---|
| 首页 | `/` |
| 分类列表 | `/{栏目前缀}/{栏目别名}/` 或 `/{栏目前缀}/{栏目ID}/` |
| 文章详情 | 由系统设置决定，通常是 `/{文章别名}.html` 或 `/{文章别名}/` |
| 标签页 | `/{标签前缀}/{标签别名}/` |
| 全部标签 | `/tags/` |
| 搜索 | `/search/{关键词}/` |
| 作者 | `/author/{用户名}/` |
| 单页 | `/{单页别名}.html` 或后台配置的地址 |
| 404 | 未匹配时由主题 `404.php` 输出 |

### 5.1 搜索结果

搜索表单不要提交到：

```
/app/toolcms/list?keyword=a
```

应提交到：

```
/search/a/
```

搜索框模板示例：

```php
<form action="/search/" method="get" class="search-form">
    <input type="text" name="keyword" value="{$params.keyword}" placeholder="搜索文章">
    <button type="submit">搜索</button>
</form>
```

如果希望地址严格变成 `/search/a/`（而不是 `/search/?keyword=a`），推荐用一个小 JS 在提交时拼接路径：

```php
<form id="search-form" action="/search/" method="get">
    <input type="text" id="search-keyword" name="keyword" value="{$params.keyword}" placeholder="搜索文章">
    <button type="submit">搜索</button>
</form>
<script>
document.getElementById('search-form').addEventListener('submit', function (e) {
    var keyword = document.getElementById('search-keyword').value.trim();
    if (!keyword) return false;
    e.preventDefault();
    location.href = '/search/' + encodeURIComponent(keyword) + '/';
});
</script>
```

服务端同时保留 `/search/?keyword=a` 的兼容跳转，避免旧链接 404。

### 5.2 作者页

作者页地址使用**用户名**，不是用户 ID：

```
/author/{username}/
```

例如 `/author/admin/`。如果生成链接时用了 `$article.user_id`，要改成 `$article.user.username` 或后台提供的作者用户名。

### 5.3 canonical

`header.php` 里：

```php
<link rel="canonical" href="{$site.canonical}">
<meta property="og:url" content="{$site.canonical}">
```

`$site.canonical` 由 TOOLCMS 控制器按当前路由生成，主题不要自己拼 `/tags/别名/`。如果 canonical 少了域名，检查：

1. 全局字段里是否有 `domain`；
2. `domain` 是否带 `https://`；
3. 主题 `theme.php` 是否又覆盖了 `canonical`；
4. 当前页面是否命中了正确的路由模板。

---

## 六、主题开发

### 6.1 主题目录

主题放在：

```
plugin/toolcms/themes/{主题名}/
```

当前 Smarty 主题采用**平铺结构**，不再有 `layout.php`、`index/`、`components/`：

```
plugin/toolcms/themes/smarty-license/
├── theme.php          主题元信息与站点文案
├── header.php         页头（导航、SEO、canonical）
├── footer.php         页脚
├── index.php          首页
├── list.php           列表页：搜索结果 / 作者 / 分类 / 标签共用
├── article.php        文章详情
├── tags.php           全部标签页
├── page.php           单页
├── 404.php            404 页
├── comment.php        评论与回复
├── sider.php          侧栏
├── static/            图片、CSS、JS
└── README.md
```

约定：

- 公共片段统一用 `{include file="header"}` 引入；
- `comment.php` 放主题根目录，不要再建 `components/`；
- 列表页不要再写 `categories.php`，分类数据直接在 `list.php` / `header.php` 里用 `$categories`、`$categoryTree`；
- 不要为了「看起来像框架」而增加 `layout.php`、`index/`、`components/` 目录。

### 6.2 theme.php

```php
<?php
return [
    'name' => '主题名称',
    'description' => '一句话说明',
    'author' => '作者',
    'version' => '1.0.0',
    'engine' => 'smarty', // 不写就是 blade

    'brand' => '站点名',
    'brand_sub' => '副标题',
    'logo' => 'theme/主题名/static/images/logo.webp',
    'keywords' => '默认关键词',
    'description' => '默认描述',
];
```

这些键会作为 `$site` 传给模板：

- `{$site.brand}`
- `{$site.brand_sub}`
- `{$site.logo}`
- `{$site.keywords}`
- `{$site.description}`

全局字段则通过：

```php
{$site.fields.domain}
{$site.fields.icp}
```

### 6.3 页面与模板对应

| 路由 | 模板 |
|---|---|
| 首页 | `index.php` |
| 搜索 / 作者 / 分类 / 标签列表 | `list.php` |
| 文章详情 | `article.php` |
| 全部标签 | `tags.php` |
| 单页 | `page.php` |
| 404 | `404.php` |

`list.php` 不要按「搜索页」「作者页」「分类页」「标签页」拆成四份。四类页面数据结构一致，只是动态字段不同：

- 搜索：`$params.keyword`、`$title`
- 作者：`$author`、`$articles`
- 分类：`$category`、`$categoryCover`
- 标签：`$tag`、`$articles`

统一用 `$articles` 循环即可。

### 6.4 常用变量

公共：

| 变量 | 说明 |
|---|---|
| `$site` | 主题文案 + 全局字段 + 当前页面信息 |
| `$site.fields` | 全局字段键值 |
| `$site.canonical` | 当前页面绝对地址 |
| `$site.template` | 当前模板名，如 `index`、`list`、`article` |
| `$categories` | 启用分类 |
| `$categoryTree` | 分类树 |
| `$tags` | 启用标签 |
| `$user` | 当前登录用户，可能为 null |

列表页：

| 变量 | 说明 |
|---|---|
| `$title` | 页面标题 |
| `$articles` | 分页文章 |
| `$paginator` | 分页器 |
| `$params` | 查询参数 |
| `$category` | 当前分类，可能为 null |
| `$tag` | 当前标签，可能为 null |
| `$author` | 当前作者，可能为 null |

文章页：

| 变量 | 说明 |
|---|---|
| `$article` | 文章 |
| `$article.title` / `summary` / `content` / `created_at` / `views` | 字段 |
| `$article.link` | 文章地址 |
| `$article.category` | 分类 |
| `$article.tags` | 标签 |
| `$relatedArticles` | 相关文章 |
| `$comments` | 评论 |
| `$liked_comments` | 当前用户点赞过的评论 ID |

单页：

| 变量 | 说明 |
|---|---|
| `$page` | 单页 |
| `$page.title` / `content` / `link` | 字段 |

> 不要再使用 `$meta` 作为主变量名；统一用 `$site` 和 `$site.meta`，避免和单页 `$page` 混淆。

### 6.5 Smarty 语法要点

详细语法见 `TEMPLATE-SYNTAX.md`，这里只列最常用：

```php
{* 注释 *}

{foreach $articles as $item}
    <a href="{$item.link}">{$item.title}</a>
{/foreach}

{if $articles}
    ...
{else}
    暂无内容
{/if}

{include file="header"}
{include file="comment"}

{text($article.content, 120)}
{raw($article.content)}
{date('Y-m-d', $article.created_at)}
{asset('themes/smarty-license/static/css/style.css')}
{$paginator}
```

注意：

- 模板里输出 HTML 正文用 `{raw(...)}`；
- 输出标题、摘要、属性用 `{text(...)}` 或 `|escape`；
- 变量取值支持 `$a.b` 和 `$a->b`；
- 空集合用 `{foreachelse}`，不要再写成 `{foreach}...{else}`；
- `{literal}` 可用；需要输出花括号时也可以写 `&#123;`。

### 6.6 新增主题步骤

1. 复制 `themes/smarty-license` 为 `themes/你的主题名`；
2. 改 `theme.php` 的 `name`、`brand`、`logo`；
3. 改平铺模板；
4. 后台「主题管理」启用；
5. 前台刷新即可；
6. 若页面没变化，删 `runtime/toolcms/template` 强制重编译。

### 6.7 主题开发注意事项

- 模板文件后缀是 `.php`，但里面写 Smarty 标签；
- 不要在模板里写 `layout`、`index/list` 这种旧路径；
- 图片路径用 `{asset(...)}` 或主题相对路径，不要写死本地磁盘路径；
- 所有页面都要有 `header.php` / `footer.php` 的引入；
- 404 页也要走 `header.php`，避免样式丢失；
- 页面标题、描述、canonical 统一在 `header.php` 里根据 `$site.template` 判断，不要在每页重复写 `<head>`。

---

## 七、TOOLCMS 插件开发

### 7.1 目录

```
plugin/toolcms/plugins/{name}/
├── plugin.php              清单（必填）
├── App.php                 插件类（可选）
├── install.sql             安装 SQL（可选）
├── uninstall.sql           卸载 SQL（可选）
├── routes.php              前台路由（可选）
├── front.php               前台动作（可选）
├── admin/view/index.blade.php  后台页面（可选）
├── model/ service/ assets/ ... 自己的代码
```

目录名规则：小写字母开头，只含小写字母、数字、下划线，2–30 位。目录名就是插件唯一标识。

> Windows 注意：清单固定叫 `plugin.php`；插件类不要叫 `Plugin.php`，本项目约定 `App.php`，类名 `App`。

### 7.2 plugin.php

```php
<?php
use plugin\toolcms\plugins\seo_tools\App;

return [
    'name' => 'seo_tools',
    'title' => 'SEO 工具',
    'description' => '一句话说明',
    'author' => 'TOOLCMS',
    'version' => '1.0.0',
    'icon' => 'layui-icon-set-fill',

    'plugin' => App::class,
    'hooks' => [],
    'admin' => [
        ['title' => 'SEO 工具', 'view' => 'index', 'weight' => 0],
    ],
    'settings' => [
        ['key' => 'default_keywords', 'title' => '默认关键词', 'type' => 'textarea', 'default' => ''],
    ],
    'install_sql' => 'install.sql',
    'uninstall_sql' => 'uninstall.sql',
    'routes' => 'routes.php',
    'builtin' => false,
];
```

`settings` 支持 `text`、`textarea`、`number`、`switch`、`select`。

### 7.3 生命周期

后台「扩展管理 → 插件」：

| 动作 | 行为 |
|---|---|
| 启用 | 执行 `install.sql` 与 `App::install()`；写启用状态；设置页进入「插件配置」；重载钩子 |
| 停用 | `App::disable()`；关闭钩子；移除「插件配置」入口；数据保留 |
| 卸载 | 停用 + `App::uninstall()` + 执行 `uninstall.sql`；清空设置；目录保留 |
| 删除 | 已安装先卸载；目录移到 `plugins/.trash/{name}-{时间戳}` |

状态文件：

```
plugin/toolcms/config/plugins.json
```

钩子加载会比对 `plugins.json` 的 mtime，启停插件不需要重启 Webman。  
但 `routes.php` 是 Webman 启动时注册的，新增/修改路由需要重载 Webman。

### 7.4 钩子

```php
use plugin\toolcms\app\service\Hook;

Hook::add('toolcms.front.output', [App::class, 'output'], 20);
Hook::listen('toolcms.admin.article.saved', $article, false);
$data = Hook::filter('toolcms.front.list.data', $data);
```

TOOLCMS 当前钩子：

| 钩子 | 类型 | 触发位置 | 参数 |
|---|---|---|---|
| `toolcms.front.output` | filter | 主题输出 HTML 后 | `($html, $context)` |
| `toolcms.front.list.data` | filter | 首页/列表/分类/标签/搜索渲染前 | `($data, $request)` |
| `toolcms.front.detail.data` | filter | 文章详情渲染前 | `($data, $request)` |
| `toolcms.front.comment.created` | action | 前台评论提交后 | `($comment, $request)` |
| `toolcms.admin.article.saved` | action | 后台新增/编辑文章后 | `($article, $isUpdate)` |
| `toolcms.admin.article.deleted` | action | 后台删除文章后 | `($ids)` |
| `toolcms.admin.dashboard.data` | filter | 数据看板渲染前 | `($data)` |

注意事项：

- 回调异常会被 Hook 捕获写日志，不要让插件把前台变 500；
- `toolcms.front.output` 的 HTML 注入必须幂等，避免重复 meta；
- 不要在钩子里做远程请求、循环查库等重活。

### 7.5 后台页面

三种方式：

**a. 纯页面**

```
/app/toolcms/admin/plugins/page?name={name}&view={view}
```

页面可用 `$plugin`、`$settings`、`$name`。

**b. 页面带逻辑**

清单菜单项加 `'action' => 'pageIndex'`，由：

```php
public function pageIndex(Request $request, array $manifest): Response
```

返回响应。

**c. 接口**

```
POST /app/toolcms/admin/plugins/api?name={name}&action={method}
```

调用 `App::{method}(Request $request, array $manifest)`，返回 `Response` 或数组（自动 JSON）。

设置页由插件自己维护，声明了 `settings` 的插件必须提供：

```
plugin/toolcms/plugins/{name}/admin/view/settings.blade.php
```

访问地址：

```
/app/toolcms/admin/plugins/settings?name={name}
```

TOOLCMS 只加载页面并传入 `$fields`、`$values`、`$plugin`、`$name`，不再提供通用设置页。保存时只接收清单里声明过的 key。

### 7.6 前台入口

不需要给每个动作注册路由：

```
/app/toolcms/plugins/{name}/{action}
```

`front.php`：

```php
<?php
return [
    'hello' => function ($request) {
        return 'hello';
    },
];
```

需要自定义路由时写 `routes.php`，并在 Webman 重载后生效。

### 7.7 插件 SQL

- `install.sql` 只建该插件自己的表，表名建议加插件前缀；
- `uninstall.sql` 必须与 `install.sql` 对齐，不能漏表；
- 没有 `uninstall.sql` 时，系统会按 `install.sql` 生成 `DROP TABLE`，但复杂表/外键建议手写；
- SQL 文件用 UTF-8；
- 安装前先备份数据库。

### 7.8 插件打包

推荐 zip 根目录直接放插件目录内容：

```
seo_tools.zip
└── plugin.php
    App.php
    install.sql
    admin/view/index.blade.php
```

不要打成 `seo_tools/seo_tools/plugin.php` 这种双层目录。上传后如果清单缺失，后台会提示。

### 7.9 编辑器插件

编辑器插件是 TOOLCMS 插件的一种特殊类型，`plugin.php` 里声明 `type=editor` 和 `editor` 配置：

```php
return [
    'name' => 'kindeditor',
    'title' => 'KindEditor 编辑器',
    'type' => 'editor',
    'plugin' => App::class,
    'editor' => [
        'title' => 'KindEditor',
        'markdown' => false, // Markdown 插件设为 true
        'assets' => [
            'js' => ['kindeditor.js'],
            'css' => [],
        ],
    ],
];
```

插件类实现静态 `render()`：

```php
public static function render(string $name, string $value, array $options = []): string
```

- `$name` 是表单字段名，`$value` 是当前内容，`$options` 可带 `id`、`height`、`editor`。
- 返回“隐藏 textarea + 初始化脚本”，并在 `window.ToolcmsEditors[id]` 注册 `getValue()` 与 `sync()`。
- 静态资源不要复制到 `public`，由 `EditorManager::assetBase($name)` 生成
  `/app/toolcms/editor/asset/{插件目录}/{文件}` 地址。
- 上传接口按插件格式对接：KindEditor 返回 `{error,url}`，TinyMCE 返回 `{location}`。
  后台上传路由为 `/app/toolcms/admin/upload/{format}`。

启用后：

- 字段类型“富文本编辑器”（`editor`）才会出现；
- 新增/编辑字段时可选“跟随当前默认”或指定某个编辑器；
- 启用编辑器插件即切换默认内容编辑器，站点设置不再单独提供选择项；
- 文章内容编辑器由 `EditorManager::activeInfo()` 决定；Markdown 插件使用 editormd，富文本插件按 HTML 保存；全部停用时退回普通文本域。

### 7.10 调试

- 看 `runtime/log` 里的 `toolcms hook [...] failed`；
- 临时打开 PHP 错误显示；
- 先停插件，确认前台正常，再逐项启用钩子；
- 改 `routes.php` 后必须重载 Webman；
- 插件目录权限要可写（启用/停用会写 `plugins.json`）。

---

## 八、自定义字段开发

### 8.1 字段存储

- 字段定义：`toolcms_fields`
- 字段值：`toolcms_field_values`
- 每个值按 `object` + `object_id` + `field_id` 存储

字段定义关键列：

| 列 | 说明 |
|---|---|
| `object` | `global` / `category` / `article` / `page` / `tag` / `comment` / `user` |
| `name` | 字段标识，模板用 `f_` 前缀提交 |
| `label` | 后台显示名 |
| `type` | `text`、`textarea`、`image`、`select` 等 |
| `options` | JSON，包含分组、选项、范围、数据源等 |

### 8.2 分组

分组保存在：

```json
{"group":"英文版"}
```

读取：

```php
FieldService::groupName($field);       // 默认组 / 英文版
FieldService::groupedFields('article'); // [组名 => Field[]]
FieldService::renderGroupedForm('article', $id);
```

没有 `group` 的旧字段自动归入「默认组」。

### 8.3 模板读取

全局字段：

```php
{$site.fields.domain}
{$site.fields.icp}
```

文章字段：

```php
{$article.fields.source}
{$article.fields.source_en}
```

具体取法以控制器传给模板的 `fields` 数组为准；如果主题里没有 `$article.fields`，可以在 `article.php` 里用：

```php
{assign var="source" value=$article.fields.source}
{$source}
```

### 8.4 字段类型

常用类型：

- `text`、`textarea`、`number`、`datetime`
- `image`、`file`
- `switch`、`color`、`slider`、`rate`、`icon`、`password`
- `radio`、`checkbox`、`select`、`transfer`
- `article`、`article_radio`、`article_checkbox`、`article_select`、`article_transfer`
- `data`、`data_radio`、`data_checkbox`、`data_select`、`data_transfer`、`data_cascade`、`data_linkage`、`data_tree`、`data_tree_select`
- `user`、`user_select`、`user_checkbox`、`role_select`、`role_checkbox`
- `channel_select`、`channel_checkbox`
- `editor`（富文本编辑器，只有安装并启用编辑器插件后才出现；可选 KindEditor、TinyMCE 等）

TOOLCMS 采用扁平的栏目与字段模型，没有「应用/模型/表单」体系，因此
`class_select`、`module_select`、`class_module`、`class_channel`、`input_select`
不做对应实现；栏目选择请使用 `channel_select` / `channel_checkbox`。
文章在 TOOLCMS 中是扁平结构，没有真正的联动/树形文章结构；
`article_unlimit`、`article_tree` 保留类型名，实际按文章穿梭框处理，
`article_linkage` 不实现，需要多选文章时使用 `article_transfer` 或 `article_checkbox`。

字段类型定义在：

```
plugin/toolcms/app/admin/service/FieldType.php
```

新增类型时要同时改：

1. `FieldType::all()` 增加类型；
2. `FieldService::renderControl()` 增加控件；
3. `FieldService::normalizeValue()` / 保存逻辑支持新值；
4. 前台模板说明。

---

## 九、常见问题

### 9.1 搜索结果地址不对

错误：

```
/app/toolcms/list?keyword=a
```

正确：

```
/search/a/
```

搜索框模板要提交到 `/search/` 并用 JS 拼路径，或后端做 301 跳转。

### 9.2 作者页是 ID

把：

```php
/author/{$article.user_id}/
```

改成：

```php
/author/{$article.user.username}/
```

并确认系统设置里作者页使用用户名。

### 9.3 canonical 没有域名

检查全局字段 `domain`，模板用：

```php
{$site.canonical}
```

不要自己拼 `$site.fields.domain . '/tags/...'`。

### 9.4 字段不显示

- 字段状态是否为启用；
- 作用对象是否选对；
- 字段分组是否为空；
- 内容编辑页是否刷新；
- 模板是否用了正确变量名；
- 清除 `runtime/toolcms/template` 缓存。

### 9.5 主题改了没变化

- 当前启用的主题是否是修改的那套；
- 是否改到了 `themes/` 下正确的目录；
- 删除 `runtime/toolcms/template`；
- 浏览器缓存；
- Smarty 编译失败时看 `runtime/log`。

### 9.6 插件启用后菜单不显示

- 后台固定菜单在 `config/admin_menu.php`，插件入口在「扩展管理 → 插件」；
- 插件设置要出现在一级「插件配置」：`plugin.php` 必须声明 `settings`，并提供 `admin/view/settings.blade.php`；
- 插件必须是启用状态；
- 当前管理员角色要有 `system.plugin` 权限；
- 插件功能页不单独挂菜单，从插件列表点「打开」进入。

### 9.7 全新安装是否包含新功能

- 表结构在 `install.sql`；
- 后台固定菜单在 `config/admin_menu.php`，插件设置菜单按插件状态动态生成；
- 动作权限由权限管理同步生成；
- 字段分组、批量复制不依赖新表列，老库也能用；
- 如果新增了表/列，必须同时改 `install.sql` 与 `uninstall.sql`。

---

## 十、开发检查清单

### 主题

- [ ] 主题目录平铺，没有 `layout.php`、`index/`、`components/`、`categories.php`
- [ ] `theme.php` 有 `name`、`engine`、`brand`
- [ ] `header.php` 有 title、keywords、description、canonical、og:url
- [ ] `list.php` 同时适配搜索、作者、分类、标签
- [ ] `article.php`、`page.php`、`tags.php`、`404.php` 都存在
- [ ] 评论用 `comment.php`
- [ ] 所有链接使用系统设置生成的地址
- [ ] 删除 `runtime/toolcms/template` 后能重新编译

### 插件

- [ ] 目录名合法
- [ ] `plugin.php` 的 `name` 与目录一致
- [ ] `App.php` 类名 `App`
- [ ] `install.sql` / `uninstall.sql` 对齐
- [ ] 钩子回调幂等、异常可控
- [ ] 后台页面只使用 `$plugin`、`$settings`、`$name`
- [ ] 新增路由后重载 Webman

### 字段

- [ ] 字段标识只含字母、数字、下划线
- [ ] 分组名清晰（默认组 / 英文版 / 日文版）
- [ ] 批量复制后缀统一（如 `_en`）
- [ ] 内容编辑页能看到对应标签页
- [ ] 模板里用 `$site.fields.xxx` 或对象 `fields.xxx`

### 后台

- [ ] 使用 Layui 原生表格/表单
- [ ] 不叠加过多自定义渐变、光晕、彩色按钮
- [ ] 列表展示必要列（ID、名称、分组、来源、状态、操作）
- [ ] 危险操作有确认提示
- [ ] 批量操作只作用于选中的自定义字段，表字段只读/可复制

---

## 十一、常用命令

```bash
# 语法检查
php -l plugin/toolcms/app/admin/service/FieldService.php
php -l plugin/toolcms/app/admin/controller/FieldController.php

# 启动本地 Webman
php windows.php

# 清模板缓存
rm -rf runtime/toolcms/template
```

Windows PowerShell：

```powershell
& "D:\phpEnv\php\php-8.5\php.exe" -l "D:\phpEnv\www\webman.org\plugin\toolcms\app\admin\service\FieldService.php"
Remove-Item -Recurse -Force "D:\phpEnv\www\webman.org\runtime\toolcms\template"
```

---

## 十二、推荐阅读顺序

1. 本文；
2. `PLUGIN-SYSTEM.md`：插件清单、钩子、生命周期；
3. `TEMPLATE-SYNTAX.md`：Smarty 语法与过滤器；
4. `plugin/toolcms/themes/smarty-license/`：平铺主题实例；
5. `plugin/toolcms/app/admin/service/FieldService.php`：字段渲染与分组；
6. `plugin/toolcms/app/admin/controller/FieldController.php`：字段 CRUD 与批量复制。

---

## 十三、版本记录

- 2026-11-19：补充字段批量复制、字段分组、内容编辑标签页、字段管理表字段列表、单页管理、主题平铺结构与本手册。

