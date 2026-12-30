<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\AdminAuth;
use support\Request;
use support\Response;

/**
 * Adapter for editor-plugin image uploads.
 *
 * KindEditor expects {url, error}, TinyMCE expects {location};
 * the original TOOLCMS upload endpoint returns {success, url}, so this layer converts the format.
 */
class EditorUploadController
{
    /**
     * Upload an image.
     * @param Request $request
     * @param string $format kindeditor|tinymce
     * @return Response
     */
    public function upload(Request $request, string $format = 'kindeditor'): Response
    {
        $format = in_array($format, ['kindeditor', 'tinymce'], true) ? $format : 'kindeditor';
        if (!AdminAuth::can('action.upload')) {
            return $this->fail($format, '无上传图片/文件权限');
        }

        $field = $format === 'tinymce' ? 'file' : 'imgFile';
        $file = $request->file($field);

        if (!$file) {
            return $this->fail($format, '没有收到图片');
        }
        if (is_array($file)) {
            $file = reset($file);
        }
        if (!$file || !$file->isValid()) {
            return $this->fail($format, '图片上传失败');
        }

        $ext = strtolower((string)$file->getUploadExtension());
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'avif'];
        if (!in_array($ext, $allowed, true)) {
            return $this->fail($format, '不支持的图片格式');
        }

        $relativeDir = 'upload/img/' . date('Ymd');
        $baseDir = rtrim(base_path(), '\\/') . '/plugin/toolcms/public/' . $relativeDir;
        if (!is_dir($baseDir) && !mkdir($baseDir, 0755, true) && !is_dir($baseDir)) {
            return $this->fail($format, '图片保存失败');
        }
        try {
            $name = bin2hex(random_bytes(16)) . '.' . $ext;
        } catch (\Throwable $e) {
            return $this->fail($format, '图片保存失败');
        }
        try {
            $file->move($baseDir . '/' . $name);
        } catch (\Throwable $e) {
            return $this->fail($format, '图片保存失败');
        }
        if (!is_file($baseDir . '/' . $name)) {
            return $this->fail($format, '图片保存失败');
        }

        $url = '/app/toolcms/' . $relativeDir . '/' . $name;
        if ($format === 'tinymce') {
            return json(['location' => $url]);
        }
        return json(['error' => 0, 'url' => $url]);
    }

    /**
     * Failure response.
     * @param string $format
     * @param string $message
     * @return Response
     */
    protected function fail(string $format, string $message): Response
    {
        if ($format === 'tinymce') {
            return json(['error' => $message], 200);
        }
        return json(['error' => 1, 'message' => $message], 200);
    }
}
