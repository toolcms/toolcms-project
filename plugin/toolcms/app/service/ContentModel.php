<?php

namespace plugin\toolcms\app\service;

use plugin\toolcms\app\admin\service\ModelService;
use plugin\toolcms\app\model\ContentCategory;
use plugin\toolcms\app\model\ContentRecord;
use support\Request;

/**
 * Model context shared by plugins/themes.
 *
 * Convention: all content-oriented plugins select the model via the model parameter (GET/POST/JSON all accepted);
 * when absent or empty it falls back to the default article, so old interfaces and calls are unaffected.
 */
class ContentModel
{
    public const DEFAULT_KEY = ModelService::DEFAULT_KEY;

    /** List of available models, ready for plugin admin dropdowns. */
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

    /** Validate and return the model key; invalid or disabled models fall back to the default model. */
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

    /** Get the model from the request; compatible with model / model_key / route params. */
    public static function fromRequest(Request $request, string $name = 'model'): string
    {
        return self::key(self::rawFromRequest($request, $name));
    }

    /** Get the raw model value from the request without fallback. */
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

    /** Get the model from the request, throwing when invalid; suitable for write operations. */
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

    /** Look up the model key from the content table; filter/hook plugins can use it to get the current list model. */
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

    /** Admin dropdown options: key => label. */
    public static function selectOptions(bool $onlyEnabled = true): array
    {
        $options = [];
        foreach (self::options($onlyEnabled) as $model) {
            $options[$model['key']] = $model['name'];
        }
        return $options;
    }
}
