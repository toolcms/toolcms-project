# TOOLCMS 初始工程骨架

基于 [webman](https://www.workerman.net/)（Workerman）的高性能内容管理系统初始包，内置 TOOLCMS 应用插件。

## 环境要求

- PHP >= 8.1（建议 8.3+）
- 扩展：`pdo_mysql`、`mbstring`、`gd`、`json`、`pcntl`（Linux）
- MySQL 5.7 / 8.0（utf8mb4）
- Composer 2.x

## 安装步骤

1. 拉取代码到本地 / 服务器

```bash
git clone <你的仓库地址> webman
cd webman
```

2. 安装依赖（首次会根据 `composer.json` 解析并生成 `vendor/`）

```bash
composer install --no-dev -o
```

3. （可选）复制环境变量模板，按需修改调试开关

```bash
cp .env.example .env
```

4. 保证 `runtime/` 目录可写（Linux 按实际运行用户调整）

```bash
mkdir -p runtime/logs runtime/sessions runtime/views
chown -R www:www runtime plugin/toolcms/public/upload
chmod -R 755 runtime plugin/toolcms/public/upload
```

5. 启动 Webman

Linux：

```bash
php start.php start
```

Windows：双击 `windows.bat`，或执行

```bash
php windows.php
```

6. 浏览器访问站点，首次进入会打开**内置安装向导**：填写数据库地址 / 库名 / 账号 / 密码，并设置后台管理员账号。安装程序会自动建库建表、写入数据库配置。

> 安装完成后配置写入 `config/database.php` 与 `config/think-orm.php`，后台入口为 `/app/toolcms/admin`。

## 目录说明

| 目录 / 文件 | 说明 |
| --- | --- |
| `app/` | 主应用控制器、中间件、进程、异常处理 |
| `config/` | 全局配置（数据库、进程、路由、视图等） |
| `support/` | 框架公共支持类与安装向导 |
| `plugin/toolcms/` | TOOLCMS 应用插件（后台、前台主题、内置子插件、安装 SQL） |
| `public/` | Web 根目录与站点图标 |
| `composer.json` | 依赖清单与自动加载规则 |
| `install.sql` | 位于 `plugin/toolcms/install.sql`，由安装向导导入 |

## 不随源码发布的内容

以下目录由运行时生成或属于本地数据，已在 `.gitignore` 中排除：

- `vendor/` —— Composer 依赖，由 `composer install` 还原
- `runtime/` —— 运行缓存、日志、会话
- `public/static-cache/` —— 静态缓存
- `plugin/toolcms/public/upload/` —— 用户上传附件（目录保留，内容不入库）
- `.env` —— 本地环境变量
- 数据库业务数据 —— 不随源码分发，由安装向导或备份 SQL 导入

## 发布前须知

`composer.json` 中的 `name`（包名）与 `authors`（作者邮箱）为占位信息，公开发布到 Gitee / Packagist 前请替换为你自己的仓库名与作者信息。
