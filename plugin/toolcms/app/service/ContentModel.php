<?php

namespace plugin\toolcms\app\service;

use plugin\toolcms\app\admin\service\ModelService;
use plugin\toolcms\app\model\ContentCategory;
use plugin\toolcms\app\model\ContentRecord;
use support\Request;

/**
 * 插件/主题共用的模型上下文。
 *
 * 约定：所有面向内容的插件都通过 model 参数（GET/POST/JSON 均可）选择模型；
 * 未传或传空时回到默认 article，保证旧接口与旧调用不受影响。
 */
class ContentModel
{
    public const DEFAULT_KEY = ModelService::DEFAULT_KEY;

    /** 可用模型列表，供插件后台下拉框直接使用。 */
    public static function options(bool $onlyEnabled = true): array
    {
        $rows = $onlyEnabled ? ModelService::enabled() : ModelService::all();
        return array_map(static function (array $row): array {
            return [
                'key' => (string) ($row['key'] ?? self::DEFAULT_KEY),
                'name' => (string) ($row['name'] ?? '文章'),
                'is_default' => (int) ($row['is_default'] ?? 0),
                'content_table' => (string) ($row['content_table'] ?? ''),
                'category_table' => (string) ($row['category_table'] ?? ''),
            ];
        }, $rows);
    }

    /** 校验并返回模型 key；非法或已停用的模型回退到默认模型。 */
    public static function key($value = null, bool $strict = false): string
    {
        $key = trim((string) $value);
        if ($key === '') {
            return self::DEFAULT_KEY;
        }
        $model = ModelService::get($key);
        if (!$model || (int) ($model['status'] ?? 0) !== 1) {
            if ($strict) {
                throw new \InvalidArgumentException('内容模型不存在或已停用：' . $key);
            }
            return self::DEFAULT_KEY;
        }
        return (string) $model['key'];
    }

    /** 从请求中取模型；兼容 model / model_key / 路由参数。 */
    public static function fromRequest(Request $request, string $name = 'model'): string
    {
        return self::key(self::rawFromRequest($request, $name));
    }

    /** 取请求中的原始模型值，不做回退。 */
    public static function rawFromRequest(Request $request, string $name = 'model')
    {
        $value = $request->get($name);
        if ($value === null || $value === '') {
            $value = $request->post($name);
        }
        if (($value === null || $value === '') && $name !== 'model_key') {
            $value = $request->get('model_key', $request->post('model_key', ''));
        }
        if ($value === null || $value === '') {
            $raw = (string) $request->rawBody();
            if ($raw !== '') {
                $json = json_decode($raw, true);
                if (is_array($json)) {
                    $value = $json[$name] ?? ($json['model_key'] ?? '');
                }
            }
        }
        return $value;
    }

    /** 从请求中取模型，非法时抛出，适合写操作。 */
    public static function requireFromRequest(Request $request, string $name = 'model'): string
    {
        $value = self::rawFromRequest($request, $name);
        if (trim((string) $value) === '') {
            return self::DEFAULT_KEY;
        }
        return self::key($value, true);
    }

    public static function model(string $key): array
    {
        return ModelService::get($key) ?? ModelService::defaultRow();
    }

    public static function content(string $key): ContentRecord
    {
        return ContentRecord::forModel(self::key($key, true));
    }

    public static function category(string $key): ContentCategory
    {
        return ContentCategory::forModel(self::key($key, true));
    }

    public static function object(string $key): string
    {
        return ModelService::contentObject(self::key($key));
    }

    public static function categoryObject(string $key): string
    {
        return ModelService::categoryObject(self::key($key));
    }

    public static function contentTable(string $key): string
    {
        return ModelService::contentTable(self::key($key));
    }

    public static function categoryTable(string $key): string
    {
        return ModelService::categoryTable(self::key($key));
    }

    /** 按内容表反查模型 key，筛选/钩子类插件可以用它拿到当前列表的模型。 */
    public static function keyForTable(string $table): string
    {
        $key = ModelService::keyForContentTable($table);
        return $key ?: self::DEFAULT_KEY;
    }

    public static function label(string $key): string
    {
        $model = self::model($key);
        return (string) ($model['name'] ?? '文章');
    }

    /** 后台下拉选项：key => 名称。 */
    public static function selectOptions(bool $onlyEnabled = true): array
    {
        $options = [];
        foreach (self::options($onlyEnabled) as $model) {
            $options[$model['key']] = $model['name'];
        }
        return $options;
    }
}
