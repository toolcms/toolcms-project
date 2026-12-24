TOOLCMS Content Management System

TOOLCMS (Webman Content Management System) is a standalone CMS built on the Webman framework. It ships its own admin panel, installer, user center, role-based permissions and plugin system.

Key Features

• Article Management: Publish, edit, delete, pin, recommend, and toggle status

• Category Management: Multi-level categories with SEO field support

• Tag Management: Add, edit, delete, and search tags, with article-tag associations

• Comment Management: Comment review, reply, delete, and like functionality

• Frontend Display: Article lists, details, categories, tags, search, and comments

• User System: One account table for frontend and admin; registration, login, profile, avatar, favorites, history and comment records

• Roles & Permissions: A user with any enabled role can enter the admin panel; users without a role are frontend-only

• Extensions: Enable, configure and upload plugins, switch themes, and manage custom fields under Settings

Installation

1. Place `plugin/toolcms` into the project `plugin/` directory and enable the plugin.

2. Open `/app/toolcms/admin/install` in a browser.

3. Fill in database host, name, user and password. “Test connection” creates the database automatically when it does not exist.

4. Fill in the administrator account, password and nickname, then submit. All `toolcms_*` tables are created, the first account is bound to the Super Admin role, and database configuration is written.

5. Visit `/app/toolcms/admin/login` to sign in.

Manual `install.sql` import is possible, but the installer is recommended so that database configuration and the first administrator are not missed.

Directory Structure

```
plugin/
  toolcms/
    install.sql                // Database schema and initial data
    readme.md                  // Plugin documentation
    api/                       // API-related code
    app/                       // Controllers, models, services, etc.
    config/                    // Route, menu, and other configurations
    public/                    // Static assets
```

Route Configuration

• Frontend Route Prefix: `/app/toolcms`

  • Article List: `/app/toolcms`

  • Article Details: `/app/toolcms/{category}/{article}.html`

  • Category Page: `/app/toolcms/{category}.html`

  • Tag Page: `/app/toolcms/tags/{tag}/`

  • Search Page: `/app/toolcms/search`

  • Comment Submission: `/app/toolcms/comment/add`


• Admin Route Prefix: `/app/toolcms/admin`

  • Article Management: `/app/toolcms/admin/article/index`

  • Category Management: `/app/toolcms/admin/category/index`

  • Tag Management: `/app/toolcms/admin/tag/index`

  • Comment Management: `/app/toolcms/admin/comment/index`


FAQ

1. Admin Menu/Page Returns 404

• Ensure paths in `plugin/toolcms/config/admin_menu.php` and `plugin/toolcms/config/route.php` follow `/app/toolcms/admin/xxx`.

• Clear Webman cache (delete cached files in `runtime/`).

• Verify database tables and initial data are correctly imported.


2. Route Conflicts or Invalid Routes

• Check `config/route.php` for duplicate route names.

• Ensure the plugin directory is named `toolcms` and matches route and menu configurations.


3. Database Connection Failed

• Verify database settings in `config/database.php` match your environment.


Custom Development Suggestions

• Controllers, models, and views follow Webman conventions and can be extended directly.

• Modify `config/admin_menu.php` for custom menus and permissions.

• Customize frontend pages in the `view/` directory.

• Supports batch query optimization for improved performance with large datasets.

• Added article ID association for content aggregation.

• Supports multi-level nesting for categories and menus, with dynamic menu rendering.


Contributions & Feedback

For suggestions or issues, please submit an Issue or PR.

---

Author: ouyangyi  
License: MIT