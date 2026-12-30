<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\ThemeService;
use support\Request;
use support\Response;

/**
 * Front-end theme management.
 */
class ThemeController
{
    /**
     * Theme list.
     * @param Request $request
     * @return Response
     */
    public function index(Request $request): Response
    {
        $page = max(1, (int)$request->get('page', 1));
        $limit = (int)$request->get('limit', 0);
        if (!in_array($limit, [10, 20, 30, 50], true)) {
            // When no limit is provided, reuse the last selection.
            $limit = (int)$request->cookie('toolcms_theme_limit', 10);
        }
        $perPage = in_array($limit, [10, 20, 30, 50], true) ? $limit : 10;
        $all = ThemeService::themes();
        $total = count($all);
        $lastPage = max(1, (int)ceil($total / $perPage));
        $page = min($page, $lastPage);
        $themes = array_slice($all, ($page - 1) * $perPage, $perPage, true);

        $response = view('themes/index', [
            'themes' => $themes,
            'active' => ThemeService::active(),
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'lastPage' => $lastPage,
        ]);
        $response->cookie('toolcms_theme_limit', (string)$perPage, 2592000, '/', '', false, false, 'Lax');

        return $response;
    }

    /**
     * Switch theme.
     * @param Request $request
     * @return Response
     */
    public function active(Request $request): Response
    {
        $name = (string)$request->post('name', '');
        if (!ThemeService::exists($name)) {
            return json(['code' => 1, 'msg' => '主题不存在，或缺少模板骨架（layout.blade.php / layout.php）']);
        }
        if ($name === ThemeService::active()) {
            return json(['code' => 0, 'msg' => '该主题正在使用']);
        }
        if (!ThemeService::setActive($name)) {
            return json(['code' => 1, 'msg' => '写入 config/themes.json 失败，请检查目录权限']);
        }
        $info = ThemeService::info($name);
        return json(['code' => 0, 'msg' => '已切换到「' . ($info['name'] ?: $name) . '」，前台已生效']);
    }

    /**
     * Copy a theme.
     * @param Request $request
     * @return Response
     */
    public function copy(Request $request): Response
    {
        $from = (string)$request->post('from', '');
        $to = (string)$request->post('to', '');
        [$ok, $msg] = ThemeService::copy($from, $to);
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }

    /**
     * Delete a theme (move it to themes/.trash).
     * @param Request $request
     * @return Response
     */
    public function remove(Request $request): Response
    {
        $name = (string)$request->post('name', '');
        [$ok, $msg] = ThemeService::remove($name);
        return json(['code' => $ok ? 0 : 1, 'msg' => $msg]);
    }
}
