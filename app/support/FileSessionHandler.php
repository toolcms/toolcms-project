<?php

namespace app\support;

use Webman\Session\FileSessionHandler as BaseFileSessionHandler;

/**
 * 文件会话处理器。
 *
 * Webman 默认只在进程启动时创建 session 目录。运行中若 runtime/sessions
 * 被手动删除，登录写会话会直接报 Server internal error。这里在每次写入前
 * 再检查一次目录，缺失时自动补建。
 */
class FileSessionHandler extends BaseFileSessionHandler
{
    public function write(string $sessionId, string $sessionData): bool
    {
        $this->ensureSavePath();
        return parent::write($sessionId, $sessionData);
    }

    protected function ensureSavePath(): void
    {
        if (!isset(static::$sessionSavePath) || static::$sessionSavePath === '') {
            return;
        }
        if (!is_dir(static::$sessionSavePath)) {
            @mkdir(static::$sessionSavePath, 0777, true);
        }
    }
}
