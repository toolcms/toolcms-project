<?php

namespace plugin\toolcms\app\admin\controller;

use support\Request;
use support\Response;

class UploadController
{
    /**
     * 图片上传接口，支持多文件
     * @param Request $request
     * @return Response
     */
    public function image(Request $request): Response
    {
        $files = $request->file('editormd-image-file');
        if (!$files) {
            // 兼容单文件上传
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
        // editor.md 的图片上传通过隐藏 iframe 提交表单，iframe 内需要把响应作为
        // HTML 文档渲染后读取 body 文本；若返回 application/json，部分浏览器会直接
        // 触发下载导致编辑器拿不到响应。这里 body 仍为 JSON，Content-Type 用 text/html。
        $headers = ['Content-Type' => 'text/html; charset=utf-8'];
        if (empty($urls)) {
            return response(json_encode([
                'success' => 0,
                'message' => '上传失败',
                'url' => ''
            ]), 200, $headers);
        }
        // editor.md 只用第一个图片
        return response(json_encode([
            'success' => 1,
            'message' => '上传成功',
            'url' => $urls[0],
            'urls' => $urls // 可扩展返回所有图片
        ]), 200, $headers);
    }

    /**
     * 文件上传接口（字段用），支持多文件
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
            // 可执行与可被浏览器当作脚本的扩展名一律拒绝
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

