<?php

namespace app\exception;

use plugin\toolcms\app\admin\service\ThemeService;
use support\exception\PageNotFoundException;
use Throwable;
use Webman\Http\Request;
use Webman\Http\Response;

/**
 * 全局异常处理器
 *
 * 只做一件事：前台 404 交给 TOOLCMS 当前主题的 index/404 模板渲染，
 * 其余异常（含后台 / 接口）一律沿用框架默认处理，避免影响其它应用。
 */
class Handler extends \support\exception\Handler
{
    public function render(Request $request, Throwable $exception): Response
    {
        if ($exception instanceof PageNotFoundException && $request->method() === 'GET' && !$request->expectsJson()) {
            $path = ltrim((string) $request->path(), '/');
            // 后台路径不接管，避免把后台的 404 渲染成前台模板
            if ($path !== '' && !str_starts_with($path, 'app/admin')) {
                try {
                    if (class_exists(ThemeService::class) && ThemeService::has('index/404')) {
                        $response = ThemeService::render('index/404', [
                            'title' => '页面不存在',
                            'metaTitle' => '页面不存在',
                            'categories' => [],
                            'categoryTree' => [],
                            'tags' => [],
                            'params' => [],
                        ]);
                        return $response->withStatus(404, 'Not Found');
                    }
                } catch (Throwable $e) {
                    // 主题模板异常时退回框架默认 404，保证不出现 500
                }
            }
        }
        return parent::render($request, $exception);
    }
}
