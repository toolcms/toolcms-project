<?php

namespace app\support;

use Webman\Session\FileSessionHandler as BaseFileSessionHandler;

/**
 * File session handler.
 *
 * By default Webman creates the session directory only when the process starts. If runtime/sessions
 * is deleted manually while running, login session writes fail with "Server internal error".
 * This checks the directory again before every write and recreates it when missing.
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
