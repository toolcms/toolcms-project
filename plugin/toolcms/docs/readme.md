# TOOLCMS 内容管理系统插件

TOOLCMS（Webman Content Management System）是基于 Webman 框架的独立内容管理系统，自带后台、安装器、用户中心、角色权限和插件体系。

## 概述

TOOLCMS 是一套完整的内容管理解决方案：后台使用 Layui + Pear，前台自带用户注册登录，安装时可配置数据库并创建超级管理员，适用于快速搭建内容型网站或作为站群底座。

账号只有一套：所有注册用户与后台人员共用 `toolcms_users`。用户拥有任意启用角色即可进入后台，权限由角色决定；没有角色的用户只能使用前台与用户中心。

## 主要功能

- **文章管理**：支持发布、编辑、删除、置顶、推荐及状态切换。
- **多模型内容**：文章是默认模型，可另建产品、案例等模型；每个模型独立内容表和分类表，分类 ID 各自从 1 开始，分类别名全局唯一，内容 URL 不带模型前缀。
- **分类管理**：支持多级分类，包含 SEO 字段配置；不同模型的分类互不干扰。
- **标签管理**：支持标签增删改查及按模型关联内容。
- **评论管理**：支持评论审核、回复、删除及点赞功能，评论按模型区分内容。
- **前台展示**：任意模型的分类列表、内容详情与评论；全站关键词搜索会遍历所有启用模型。
- **用户体系**：注册、登录、资料、头像、收藏、浏览历史与评论记录；后台“用户”入口统一管理所有账号。
- **角色权限**：菜单访问权限与管理执行权限分开；菜单权限决定能进入哪些后台模块，管理权限决定进入后能否新增、编辑、删除、移动、复制、上传图片/文件。缺少执行权限时，点击对应按钮会立即提示“无某权限”，不会先弹窗、提交后才返回 403。绑定角色即获得后台身份，未绑定角色为前台普通用户。
- **附件管理**：删除附件后自动扫描 `plugin/toolcms/public`，清理不再包含任何文件的空文件夹；也可在「系统清理」页手动执行“清理空目录”。清理只删空文件夹，不动文件。
- **系统清理**：缓存、编译视图、模板缓存、临时文件、国学缓存与插件市场缓存可一键清理；国学相关缓存只在国学应用启用并产生缓存后显示。运行日志和备份单独放在「运行数据与日志」组，默认不勾选，删除不影响运行但不可恢复。
- **菜单管理**：系统设置下可上移、下移一级菜单和子菜单；顺序保存在 `plugin/toolcms/config/menu_order.json`，不写数据库，删除该文件即恢复默认。模型菜单会自动出现在内容管理下。
- **编辑器上传**：没有上传图片/文件权限时返回文字提示“无上传图片/文件权限”，不再显示 `HTTP Error: 403`。
- **扩展管理**：插件启停、配置和上传，以及主题切换；字段管理归入「系统」菜单。
- **字段管理**：字段管理页按对象和字段组切换，字段组 Tab 位于表格卡片顶部；复制字段单独归入对应组，默认组不再混入 `title_en` 等字段。模型字段直接建真实数据库列，新增建列、复制建列、删除删列。

## 安装步骤

### 环境要求
- Webman 1.x / PHP 8.1+ / MySQL 5.7+（推荐 8.0）。
- 安装以下扩展（用于 Blade 模板和分页）：
  ```bash
  composer require psr/container webman/blade jasongrimes/paginator
  ```

### 安装流程
1. 将 `plugin/toolcms` 放入项目 `plugin/` 目录并启用插件。
2. 浏览器打开 `/app/toolcms/admin/install`。
3. 填写数据库地址、库名、账号密码，点击“测试连接”（目标库不存在会自动创建）。
4. 填写首个账号（安装后自动绑定“超级管理员”角色）、密码、昵称，提交安装；系统会导入全部 `toolcms_*` 表并写入数据库配置。
5. 安装完成后访问 `/app/toolcms/admin/login` 登录后台。

也可以手动导入 `plugin/toolcms/install.sql`，但推荐使用安装器，避免漏配数据库与管理员。


## 目录结构

```
plugin/toolcms/
├── install.sql           // 全新安装的数据库结构与初始数据
├── migrations/           // 旧库升级脚本（如双账号表合并）
├── readme.md            // 插件说明文档
├── api/                // API 相关代码
├── app/                // 控制器、模型、服务等
├── config/             // 路由、菜单等配置
├── public/             // 静态资源
├── view/               // Blade 模板视图
```

## 路由说明

### 前台路由（前缀：`/app/toolcms`）
- 文章列表：`/app/toolcms`
- 文章详情：`/app/toolcms/{栏目别名}/{文章别名}.html`
- 分类页：`/app/toolcms/{栏目别名}.html`
- 标签页：`/app/toolcms/tags/{标签名称}/`
- 搜索页：`/app/toolcms/search`
- 评论提交：`/app/toolcms/comment/add`

### 后台路由（前缀：`/app/toolcms/admin`）
- 文章管理：`/app/toolcms/admin/article/index`
- 分类管理：`/app/toolcms/admin/category/index`
- 标签管理：`/app/toolcms/admin/tag/index`
- 评论管理：`/app/toolcms/admin/comment/index`
- 用户管理：`/app/toolcms/admin/user/index`（全部账号统一入口）
- 角色权限：`/app/toolcms/admin/role/index`
- 扩展管理：插件 `/app/toolcms/admin/plugins/index`、主题 `/app/toolcms/admin/themes/index`
- 系统：站点设置 `/app/toolcms/admin/setting/index`、字段 `/app/toolcms/admin/field/index`
- 插件设置：`/app/toolcms/admin/plugins/settings?name={插件目录}`（只列已启用且声明了设置项的插件）

## 常见问题
1. **后台菜单或页面 404**
   - 确保 `plugin/toolcms/config/admin_menu.php` 和 `plugin/toolcms/config/route.php` 路径正确，均为 `/app/toolcms/admin/xxx`。
   - 清理 Webman 缓存：删除 `runtime/` 目录下的缓存文件。
   - 确认数据库表和初始数据已正确导入。

2. **路由冲突或无效**
   - 检查 `config/route.php` 是否存在同名路由冲突。
   - 确保插件目录名为 `toolcms`，并与路由、菜单配置一致。

3. **数据库连接失败**
   - 检查 `config/database.php` 数据库配置，确保与实际环境一致。

4. **MySQL 8.0 以下版本兼容性**
   - 在 `install.sql` 中，将 `utf8mb4_0900_ai_ci` 替换为 `utf8mb4_general_ci`。

5. **CSRF 保护**
   - 使用 `csrf_token` 和 `csrf_field`。
   - 已新增 `autoload.php` 和 `functions.php`，提供简化的自定义函数替代。

6. **分页支持**
   - 确保已安装分页扩展：
     ```bash
     composer require jasongrimes/paginator
     ```

