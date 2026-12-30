<?php

namespace app\exception;

use plugin\toolcms\app\admin\service\ThemeService;
use support\exception\PageNotFoundException;
use Throwable;
use Webman\Http\Request;
use Webman\Http\Response;

/**
 * Global exception handler.
 *
 * Does exactly one thing: front-end 404s are rendered with the current TOOLCMS theme's index/404
 * template; all other exceptions (including admin / API) keep the framework default handling so
 * other applications are not affected.
 */
class Handler extends \support\exception\Handler
{
    public function render(Request $request, Throwable $exception): Response
    {
        if ($exception instanceof PageNotFoundException && $request->method() === 'GET' && !$request->expectsJson()) {
            $path = ltrim((string) $request->path(), '/');
            // Do not take over admin paths, to avoid rendering admin 404s with the front-end template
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
                    // If the theme template throws, fall back to the framework default 404 to avoid a 500
                }
            }
        }
        return parent::render($request, $exception);
    }
}
