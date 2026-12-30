<?php

namespace plugin\toolcms\app\admin\controller;

use support\Request;
use support\Response;

/**
 * System settings: category/article URL structure and user registration; saved to plugin/toolcms/config/.
 */
class SettingController
{
    /**
     * Settings page.
     * @param Request $request
     * @return Response
     */
    public function index(Request $request): Response
    {
        $defaults = [
            'category_prefix' => '',
            'category_key' => 'slug',
            'tag_prefix' => 'tags',
            'tag_key' => 'slug',
            'article_in_category' => true,
            'article_suffix' => '.html',
            'enable_301' => true,
            'home_mode' => 'app',
        ];
        $entryOk = \plugin\toolcms\app\support\TcRuntime::runtimeStatus();
        $entryInfo = \plugin\toolcms\app\support\TcRuntime::meta();
        return view('setting/index', [
            'routing' => array_merge($defaults, (array) config('plugin.toolcms.routing', [])),
            'member' => ['register_enable' => (bool)config('plugin.toolcms.member.register_enable', true)],
            'entry' => [
                'ok' => $entryOk,
                'local' => !empty($entryInfo['local']),
                'hostText' => \plugin\toolcms\app\support\TcRuntime::hostText() ?: '—',
                'expireText' => \plugin\toolcms\app\support\TcRuntime::expireText(),
            ],
        ]);
    }

    /**
     * Save settings (write back to config files; takes effect after a webman restart).
     * @param Request $request
     * @return Response
     */
    public function save(Request $request): Response
    {
        $prefix = trim((string) $request->post('category_prefix', ''), "/ \t");
        if ($prefix !== '' && !preg_match('/^[A-Za-z0-9_-]{1,30}$/', $prefix)) {
            return json(['code' => 1, 'msg' => '栏目前缀只能包含字母、数字、下划线、短横线，最长 30 位']);
        }

        $suffix = (string) $request->post('article_suffix', '.html');
        if (!in_array($suffix, ['.html', '.htm', ''], true)) {
            return json(['code' => 1, 'msg' => '文章后缀只能选择 .html、.htm 或留空']);
        }

        $categoryKey = (string) $request->post('category_key', 'slug');
        if (!in_array($categoryKey, ['slug', 'id'], true)) {
            return json(['code' => 1, 'msg' => '栏目地址只能选择栏目别名或栏目 ID']);
        }

        $tagPrefix = trim((string) $request->post('tag_prefix', 'tags'), "/ \t");
        if ($tagPrefix === '') {
            $tagPrefix = 'tags';
        }
        if (!preg_match('/^[A-Za-z0-9_-]{1,30}$/', $tagPrefix)) {
            return json(['code' => 1, 'msg' => '标签前缀只能包含字母、数字、下划线、短横线，最长 30 位']);
        }

        $homeMode = (string) $request->post('home_mode', 'app');
        if (!in_array($homeMode, ['app', 'root'], true)) {
            $homeMode = 'app';
        }

        $tagKey = (string) $request->post('tag_key', 'slug');
        if (!in_array($tagKey, ['slug', 'id', 'name'], true)) {
            return json(['code' => 1, 'msg' => '标签地址只能选择标签别名、标签 ID 或标签名称']);
        }

        $data = [
            'category_prefix' => $prefix,
            'category_key' => $categoryKey,
            'tag_prefix' => $tagPrefix,
            'tag_key' => $tagKey,
            'article_in_category' => (bool) $request->post('article_in_category', 0),
            'article_suffix' => $suffix,
            'enable_301' => (bool) $request->post('enable_301', 0),
            'home_mode' => $homeMode,
        ];

        $file = base_path() . '/plugin/toolcms/config/routing.php';
        $content = "<?php\n\nreturn " . var_export($data, true) . ";\n";
        if (@file_put_contents($file, $content) === false) {
            return json(['code' => 1, 'msg' => '写入配置失败，请检查 plugin/toolcms/config 目录权限']);
        }

        $memberFile = base_path() . '/plugin/toolcms/config/member.php';
        $memberContent = "<?php\n\nreturn " . var_export([
            'register_enable' => (bool)$request->post('member_register_enable', 0),
        ], true) . ";\n";
        if (@file_put_contents($memberFile, $memberContent) === false) {
            return json(['code' => 1, 'msg' => '写入用户注册配置失败，请检查 plugin/toolcms/config 目录权限']);
        }

        // Route rules are registered at process start; after writing, webman's file monitor auto-reloads workers and routes.
        return json([
            'code' => 0,
            'msg' => '已保存，webman 会在数秒内自动重载生效',
        ]);
    }

    /**
     * Reload health check: after saving, the front end polls this URL; a response means the worker has finished reloading.
     * @param Request $request
     * @return Response
     */
    public function ping(Request $request): Response
    {
        return json(['code' => 0, 'ts' => time()]);
    }
}
