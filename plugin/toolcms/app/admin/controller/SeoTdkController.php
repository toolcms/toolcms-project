<?php

namespace plugin\toolcms\app\admin\controller;

use Webman\Http\Request;
use plugin\toolcms\app\service\SeoTdk;

/**
 * Cross-app "Page TDK Center" admin.
 *
 * Routes are mounted under /app/toolcms/admin/setting, reusing the system.setting menu permission and action.edit semantics;
 * no new role permission item is added; CSRF is injected and verified automatically by the admin CsrfGuard.
 */
class SeoTdkController
{
    /**
     * TDK center page (delivers the current/default rules of all apps in one response).
     */
    public function index(Request $request)
    {
        $payload = SeoTdk::adminPayload();
        $payloadJson = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        return view('seo-tdk/index', [
            'payloadJson' => $payloadJson,
            'appCount' => count($payload['apps']),
        ]);
    }

    /**
     * Save (action=save) or restore defaults (action=reset) for one group of rules of one app.
     */
    public function save(Request $request)
    {
        $app = trim((string) $request->post('app', ''));
        $group = trim((string) $request->post('group', ''));
        $action = trim((string) $request->post('action', 'save'));

        if (!SeoTdk::isValidApp($app)) {
            return json(['code' => 1, 'msg' => '应用标识不合法']);
        }
        if (!SeoTdk::isValidGroup($group)) {
            return json(['code' => 1, 'msg' => '分组标识不合法']);
        }

        if ($action === 'reset') {
            [$ok, $msg] = SeoTdk::resetGroup($app, $group);
            $fields = SeoTdk::currentGroup($app, $group)['fields'];
            return json([
                'code' => $ok ? 0 : 1,
                'msg' => $msg,
                'data' => ['fields' => SeoTdk::fieldsForJson($fields)],
            ]);
        }

        $raw = (string) $request->post('json', '');
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return json(['code' => 1, 'msg' => 'JSON 格式不正确，请检查括号、引号与逗号后再保存']);
        }

        // Compatible with both {"fields":{...}} and a direct rules-map / list submission.
        $fields = array_key_exists('fields', $decoded) ? $decoded['fields'] : $decoded;

        [$ok, $msg] = SeoTdk::saveGroup($app, $group, $fields);
        $normalized = SeoTdk::currentGroup($app, $group)['fields'];

        return json([
            'code' => $ok ? 0 : 1,
            'msg' => $msg,
            'data' => ['fields' => SeoTdk::fieldsForJson($normalized)],
        ]);
    }
}
