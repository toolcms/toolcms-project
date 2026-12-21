<?php

namespace plugin\toolcms\app\admin\controller;

use plugin\toolcms\app\admin\service\ModelService;
use plugin\toolcms\app\admin\service\FieldService;
use plugin\toolcms\app\model\Field;
use support\Db;
use support\Request;
use support\Response;

class ModelController
{
    public function index(Request $request): Response
    {
        return view('model/index');
    }

    public function getList(Request $request): Response
    {
        $rows = [];
        foreach (ModelService::all() as $model) {
            $contentCount = 0;
            $categoryCount = 0;
            $contentTable = (string) ($model['content_table'] ?? '');
            $categoryTable = (string) ($model['category_table'] ?? '');
            try {
                if ($contentTable !== '') {
                    $contentCount = Db::connection('mysql')->table($contentTable)->count();
                }
                if ($categoryTable !== '') {
                    $categoryCount = Db::connection('mysql')->table($categoryTable)->count();
                }
            } catch (\Throwable $e) {
            }
            $model['content_count'] = $contentCount;
            $model['category_count'] = $categoryCount;
            $model['is_default_text'] = (int) ($model['is_default'] ?? 0) ? '是' : '否';
            $model['status_text'] = (int) ($model['status'] ?? 0) ? '启用' : '停用';
            $rows[] = $model;
        }
        return json(['code' => 0, 'msg' => 'success', 'count' => count($rows), 'data' => $rows]);
    }

    public function save(Request $request): Response
    {
        if (strtoupper($request->method()) === 'GET') {
            return json(['code' => 1, 'msg' => '请求方式不正确']);
        }
        [$ok, $msg, $model] = ModelService::create(
            (string) $request->input('key', ''),
            (string) $request->input('name', ''),
            [
                'sort' => (int) $request->input('sort', 0),
                'icon' => trim((string) $request->input('icon', 'layui-icon-file')),
                'list_template' => trim((string) $request->input('list_template', '')),
                'detail_template' => trim((string) $request->input('detail_template', '')),
                'category_template' => trim((string) $request->input('category_template', '')),
            ]
        );
        if (!$ok) {
            return json(['code' => 1, 'msg' => $msg]);
        }
        return json(['code' => 0, 'msg' => $msg, 'data' => $model]);
    }

    public function update(Request $request): Response
    {
        if (strtoupper($request->method()) === 'GET') {
            return json(['code' => 1, 'msg' => '请求方式不正确']);
        }
        $key = trim((string) $request->input('key', ''));
        if (!ModelService::get($key)) {
            return json(['code' => 1, 'msg' => '模型不存在']);
        }
        $name = trim((string) $request->input('name', ''));
        if ($name === '') {
            return json(['code' => 1, 'msg' => '模型名称不能为空']);
        }
        ModelService::update($key, [
            'name' => $name,
            'status' => (int) $request->input('status', 1) ? 1 : 0,
            'sort' => (int) $request->input('sort', 0),
            'icon' => trim((string) $request->input('icon', 'layui-icon-file')),
            'list_template' => trim((string) $request->input('list_template', '')),
            'detail_template' => trim((string) $request->input('detail_template', '')),
            'category_template' => trim((string) $request->input('category_template', '')),
        ]);
        return json(['code' => 0, 'msg' => '更新成功']);
    }

    public function status(Request $request): Response
    {
        $key = trim((string) $request->input('key', ''));
        $status = (int) $request->input('status', 0) ? 1 : 0;
        $model = ModelService::get($key);
        if (!$model) {
            return json(['code' => 1, 'msg' => '模型不存在']);
        }
        if ((int) ($model['is_default'] ?? 0) === 1 && $status === 0) {
            return json(['code' => 1, 'msg' => '默认模型不能停用']);
        }
        ModelService::update($key, ['status' => $status]);
        return json(['code' => 0, 'msg' => '操作成功']);
    }

    public function delete(Request $request): Response
    {
        $key = trim((string) $request->input('key', ''));
        $model = ModelService::get($key);
        if (!$model) {
            return json(['code' => 1, 'msg' => '模型不存在']);
        }
        if ((int) ($model['is_default'] ?? 0) === 1) {
            return json(['code' => 1, 'msg' => '默认模型不能删除']);
        }
        $contentTable = (string) ($model['content_table'] ?? '');
        $categoryTable = (string) ($model['category_table'] ?? '');
        $contentCount = Db::connection('mysql')->table($contentTable)->count();
        $categoryCount = Db::connection('mysql')->table($categoryTable)->count();
        if ($contentCount > 0 || $categoryCount > 0) {
            return json([
                'code' => 1,
                'msg' => '模型下还有 ' . $contentCount . ' 条内容和 ' . $categoryCount . ' 个分类，请先清空后再删除',
            ]);
        }

        Field::where('object', ModelService::contentObject($key))
            ->orWhere('object', ModelService::categoryObject($key))
            ->delete();
        Db::connection('mysql')->table('toolcms_category_index')->where('model_key', $key)->delete();
        foreach (['toolcms_article_tag', 'toolcms_comments', 'toolcms_comment_likes', 'toolcms_user_likes', 'toolcms_user_histories'] as $table) {
            try {
                Db::connection('mysql')->table($table)->where('model_key', $key)->delete();
            } catch (\Throwable $e) {
            }
        }
        Db::connection('mysql')->table('toolcms_models')->where('key', $key)->delete();
        Db::connection('mysql')->statement('DROP TABLE IF EXISTS `' . $contentTable . '`');
        Db::connection('mysql')->statement('DROP TABLE IF EXISTS `' . $categoryTable . '`');

        return json(['code' => 0, 'msg' => '模型已删除']);
    }

    public function fields(Request $request): Response
    {
        $key = trim((string) $request->input('key', ''));
        $model = ModelService::get($key);
        if (!$model) {
            return json(['code' => 1, 'msg' => '模型不存在']);
        }
        return json(['code' => 0, 'msg' => 'ok', 'data' => [
            'content' => FieldService::groupNames(ModelService::contentObject($key)),
            'category' => FieldService::groupNames(ModelService::categoryObject($key)),
        ]]);
    }
}
