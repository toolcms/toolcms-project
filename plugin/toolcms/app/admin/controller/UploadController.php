<?php

namespace plugin\toolcms\app\admin\controller;

use support\Request;
use support\Response;

class UploadController
{
    /**
     * Image upload endpoint, supports multiple files.
     * @param Request $request
     * @return Response
     */
    public function image(Request $request): Response
    {
        $files = $request->file('editormd-image-file');
        if (!$files) {
            // Support single-file upload.
            $file = $request->file();
            $files = $file ? [$file[key($file)]] : [];
        } elseif (!is_array($files)) {
            $files = [$files];
        }
        $urls = [];
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'avif'];
        foreach ($files as $file) {
            if (!$file || !$file->isValid()) {
                continue;
            }
            $ext = strtolower((string)$file->getUploadExtension());
            if (!in_array($ext, $allowed, true)) {
                continue;
            }
            $relative_dir = 'upload/img/' . date('Ymd');
            $base_dir = rtrim(base_path(), '\\/') . '/plugin/toolcms/public/' . $relative_dir;
            if (!is_dir($base_dir) && !mkdir($base_dir, 0755, true) && !is_dir($base_dir)) {
                continue;
            }
            try {
                $name = bin2hex(random_bytes(16)) . ".{$ext}";
            } catch (\Throwable $e) {
                continue;
            }
            $full_path = $base_dir . '/' . $name;
            try {
                $file->move($full_path);
            } catch (\Throwable $e) {
                continue;
            }
            if (!is_file($full_path)) {
                continue;
            }
            $urls[] = '/app/toolcms/' . $relative_dir . '/' . $name;
        }
        // editor.md image upload submits the form via a hidden iframe; inside the iframe the response must be rendered as
        // Read the body text after rendering an HTML document; if the response is application/json, some browsers will directly
        // Triggering a download leaves the editor without a response. Here the body is still JSON but Content-Type is text/html.
        $headers = ['Content-Type' => 'text/html; charset=utf-8'];
        if (empty($urls)) {
            return response(json_encode([
                'success' => 0,
                'message' => '上传失败',
                'url' => ''
            ]), 200, $headers);
        }
        // editor.md uses only the first image.
        return response(json_encode([
            'success' => 1,
            'message' => '上传成功',
            'url' => $urls[0],
            'urls' => $urls // Extensible: returns all images.
        ]), 200, $headers);
    }

    /**
     * File upload endpoint (for fields), supports multiple files.
     * @param Request $request
     * @return Response
     */
    public function file(Request $request): Response
    {
        $urls = [];
        foreach ($request->file() as $file) {
            if (!$file || !$file->isValid()) {
                continue;
            }
            $ext = strtolower((string)$file->getUploadExtension());
            // Extensions that are executable or can be treated as scripts by the browser are rejected unconditionally.
            $forbidden = ['php', 'php3', 'php4', 'php5', 'phtml', 'phar', 'css', 'js', 'html', 'htm', 'shtml', 'asp', 'aspx', 'jsp', 'exe', 'bat', 'cmd', 'sh', 'ps1', 'ini', 'htaccess'];
            if (in_array($ext, $forbidden, true)) {
                continue;
            }
            $relative_dir = 'upload/file/' . date('Ymd');
            $base_dir = rtrim(base_path(), '\\/') . '/plugin/toolcms/public/' . $relative_dir;
            if (!is_dir($base_dir) && !mkdir($base_dir, 0755, true) && !is_dir($base_dir)) {
                continue;
            }
            try {
                $name = bin2hex(random_bytes(16)) . ($ext !== '' ? ".{$ext}" : '');
            } catch (\Throwable $e) {
                continue;
            }
            $full_path = $base_dir . '/' . $name;
            try {
                $file->move($full_path);
            } catch (\Throwable $e) {
                continue;
            }
            if (!is_file($full_path)) {
                continue;
            }
            $urls[] = '/app/toolcms/' . $relative_dir . '/' . $name;
        }
        if (empty($urls)) {
            return json(['success' => 0, 'message' => '上传失败', 'url' => '']);
        }
        return json(['success' => 1, 'message' => '上传成功', 'url' => $urls[0], 'urls' => $urls]);
    }
}

