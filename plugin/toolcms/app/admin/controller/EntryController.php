<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\support\TcRuntime;
use support\Request;
use support\Response;

/**
 * Admin entry page and code save endpoint.
 *
 * Mirrors tool_hanxue AdminController::entry/entrySave: the routes are registered
 * outside the TcRuntimeAdmin gate (see config/route.php), so the page stays
 * reachable while the runtime record is unconfigured. Login is enforced by the
 * plugin ToolcmsAdminAuth middleware and the POST is protected by CsrfGuard.
 */
class EntryController
{
    /**
     * Render the entry status page and code form.
     */
    public function entry(Request $request): Response
    {
        return view('entry/index', [
            'entryMeta' => TcRuntime::meta(),
            'entryHosts' => TcRuntime::hostText(),
            'entryExpire' => TcRuntime::expireText(),
            'csrfToken' => TcRuntime::csrfToken($request),
        ], 'admin', 'toolcms');
    }

    /**
     * Validate and persist a pasted access code.
     */
    public function entrySave(Request $request): Response
    {
        $code = (string) $request->post('code', '');
        $result = TcRuntime::importRecord($code);

        if (!empty($result['ok'])) {
            return json([
                'code' => 0,
                'msg' => $result['msg'],
            ]);
        }

        // HTTP 400 keeps the admin AJAX handler on the error branch.
        return response(
            json_encode([
                'code' => 1,
                'msg' => $result['msg'],
            ], JSON_UNESCAPED_UNICODE),
            400,
            ['Content-Type' => 'application/json; charset=utf-8']
        );
    }
}
