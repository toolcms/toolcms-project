<?php

namespace plugin\toolcms\app\controller;

use plugin\toolcms\app\service\PluginLoader;
use support\Request;
use support\Response;

/**
 * Static assets for the editor plugin.
 *
 * URL: /app/toolcms/editor/asset/{plugin-dir}/{file-path}
 * Only files inside enabled plugins of type=editor are served, so the whole plugins directory is never exposed.
 */
class EditorAssetController
{
    /**
     * Public by default; the editor is loaded inside admin pages and the assets themselves contain no sensitive data.
     * @var string
     */
    protected $noNeedLogin = '*';

    /**
     * Output an asset file.
     * @param Request $request
     * @param string $name Plugin directory name.
     * @param string $path Relative file path.
     * @return Response
     */
    public function serve(Request $request, string $name = '', string $path = ''): Response
    {
        if ($name === '') {
            $name = (string)$request->input('name', '');
        }
        if ($path === '') {
            $path = (string)$request->input('file', '');
        }
        if (!PluginLoader::isValidName($name)) {
            return response('not found', 404);
        }
        $manifest = PluginLoader::manifest($name);
        if ($manifest === null || !PluginLoader::isEnabled($name)) {
            return response('not found', 404);
        }
        if ((string)($manifest['type'] ?? '') !== 'editor') {
            return response('not found', 404);
        }

        $path = str_replace('\\', '/', (string)$path);
        $path = ltrim($path, '/');
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '..')) {
            return response('not found', 404);
        }

        $base = PluginLoader::pluginPath($name);
        $realBase = realpath($base);
        $realFile = realpath($base . '/' . $path);
        if ($realBase === false || $realFile === false
            || !str_starts_with($realFile, $realBase . DIRECTORY_SEPARATOR)
            || !is_file($realFile)) {
            return response('not found', 404);
        }

        $ext = strtolower(pathinfo($realFile, PATHINFO_EXTENSION));
        $mime = [
            'css' => 'text/css; charset=utf-8',
            'js' => 'application/javascript; charset=utf-8',
            'json' => 'application/json; charset=utf-8',
            'map' => 'application/json; charset=utf-8',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'ico' => 'image/x-icon',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            'eot' => 'application/vnd.ms-fontobject',
            'html' => 'text/html; charset=utf-8',
            'htm' => 'text/html; charset=utf-8',
            'txt' => 'text/plain; charset=utf-8',
        ][$ext] ?? 'application/octet-stream';

        return response((string)file_get_contents($realFile), 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string)filesize($realFile),
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
