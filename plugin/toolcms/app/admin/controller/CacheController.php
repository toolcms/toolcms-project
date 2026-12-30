<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\CacheService;
use plugin\toolcms\app\admin\service\EmptyDirectoryCleaner;
use support\Request;
use support\Response;

/**
 * System Settings -> System Cleanup.
 */
class CacheController
{
    public function index(Request $request): Response
    {
        $catalog = CacheService::catalog();
        $safe = array_values(array_filter($catalog, fn($entry) => $entry['group'] === CacheService::GROUP_SAFE));
        $themes = array_values(array_filter($catalog, fn($entry) => $entry['group'] === CacheService::GROUP_THEME));
        $data = array_values(array_filter($catalog, fn($entry) => $entry['group'] === CacheService::GROUP_DATA));
        $protected = array_values(array_filter($catalog, fn($entry) => $entry['group'] === CacheService::GROUP_PROTECTED));

        return view('cache/index', [
            'groups' => [
                [
                    'key' => 'safe',
                    'title' => '安全缓存',
                    'note' => '删除后会自动重建，可以放心清理。',
                    'entries' => $safe,
                ],
                [
                    'key' => 'theme',
                    'title' => '未启用主题资源',
                    'note' => '主题仍然安装但未启用。删除后再次启用前需要重新导入主题包，否则图片和 CSS 会缺失；默认不勾选。',
                    'entries' => $themes,
                ],
                [
                    'key' => 'data',
                    'title' => '运行数据与日志',
                    'note' => '删除后前后台仍能正常运行，但日志和备份内容不可恢复；默认不勾选。',
                    'entries' => $data,
                ],
                [
                    'key' => 'protected',
                    'title' => '使用中，不可删除',
                    'note' => '当前启用的主题和编辑器资源。',
                    'entries' => $protected,
                ],
            ],
            'safe_total' => CacheService::totals($safe),
            'theme_total' => CacheService::totals($themes),
            'data_total' => CacheService::totals($data),
            'cache_url' => CacheService::remoteUrl(),
        ]);
    }

    /**
     * Clean cache entries selected in the UI.
     */
    public function clear(Request $request): Response
    {
        $ids = $request->post('ids', []);
        if (!is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_filter($ids, fn($id) => is_string($id) && $id !== ''));
        if ($ids === []) {
            return json(['code' => 1, 'msg' => '请先勾选要清理的项目']);
        }

        $result = CacheService::clearSelected($ids);
        if (!$result['ok']) {
            return json(['code' => 1, 'msg' => '已有清理任务正在执行，请稍后重试']);
        }

        $parts = [];
        if ($result['files'] > 0) {
            $parts[] = '已清理 ' . $result['files'] . ' 个文件，释放 ' . $result['human'];
        }
        if ($result['protected'] > 0) {
            $parts[] = $result['protected'] . ' 项正在使用，已跳过';
        }
        if ($result['failed'] > 0) {
            $parts[] = $result['failed'] . ' 项未能删除，可能正在被占用';
        }
        $message = $parts === [] ? '没有可清理的文件' : implode('；', $parts);

        return json([
            'code' => 0,
            'msg' => $message,
            'files' => $result['files'],
            'bytes' => $result['bytes'],
            'size' => $result['human'],
            'failed' => $result['failed'],
            'protected' => $result['protected'],
            'duration_ms' => $result['duration_ms'],
        ]);
    }

    /**
     * Clean empty directories under plugin/toolcms/public that contain no files.
     */
    public function emptyDirs(Request $request): Response
    {
        $root = rtrim(base_path('plugin/toolcms/public'), '/\\');
        $removed = EmptyDirectoryCleaner::clean($root);

        return json([
            'code' => 0,
            'msg' => $removed > 0 ? "已清理 {$removed} 个空文件夹" : '没有需要清理的空文件夹',
            'removed' => $removed,
        ]);
    }

    /**
     * Reset the external cleanup token.
     */
    public function token(Request $request): Response
    {
        $token = CacheService::rotateToken();
        if ($token === '') {
            return json(['code' => 1, 'msg' => '无法生成令牌，请检查 runtime/toolcms 目录权限']);
        }
        return json([
            'code' => 0,
            'msg' => '令牌已重置，旧地址立即失效',
            'url' => CacheService::remoteUrl(),
        ]);
    }
}
