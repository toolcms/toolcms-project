<?php

namespace plugin\toolcms\app\controller;

use plugin\toolcms\app\admin\service\CacheService;
use support\Request;
use support\Response;

/**
 * Cache purge for out-of-band (no-login) calls.
 *
 * The URL carries a fixed token and can only purge regenerable caches; it does not rely on an admin session.
 */
class CacheController
{
    public function clear(Request $request): Response
    {
        $token = (string)($request->get('token') ?? $request->post('token') ?? '');
        if (!CacheService::verifyToken($token)) {
            return new Response(403, [
                'Content-Type' => 'application/json; charset=utf-8',
                'Cache-Control' => 'no-store',
            ], json_encode([
                'code' => 403,
                'msg' => '令牌无效',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $result = CacheService::clearSafe();
        if (!$result['ok']) {
            return new Response(429, [
                'Content-Type' => 'application/json; charset=utf-8',
                'Cache-Control' => 'no-store',
            ], json_encode([
                'code' => 429,
                'msg' => '已有清理任务正在执行，请稍后重试',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $message = '安全缓存已清理：' . $result['files'] . ' 个文件，释放 ' . $result['human'];
        if ($result['failed'] > 0) {
            $message .= '，' . $result['failed'] . ' 项未能删除（可能正在被占用）';
        }

        $response = json([
            'code' => 0,
            'msg' => $message,
            'files' => $result['files'],
            'bytes' => $result['bytes'],
            'size' => $result['human'],
            'failed' => $result['failed'],
            'duration_ms' => $result['duration_ms'],
        ]);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }
}
