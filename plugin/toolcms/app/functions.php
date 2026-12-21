<?php
if (!function_exists('csrf_token')) {
    function csrf_token()
    {
        $token = md5(uniqid('', true));
        \request()->session()->set('csrf_token', $token);
        return $token;
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field()
    {
        return '<input type="hidden" name="_token" value="' . csrf_token() . '">';
    }
}

if (!function_exists('toolcms_front_base')) {
    /**
     * 前台内容地址前缀：首页入口为根域名时为空，否则为 /app/toolcms。
     * 所有对外的文章、栏目、标签、单页、作者、搜索链接都必须经过这里。
     */
    function toolcms_front_base(): string
    {
        return config('plugin.toolcms.routing.home_mode', 'app') === 'root' ? '' : '/app/toolcms';
    }
}

if (!function_exists('toolcms_front_url')) {
    /**
     * 拼出跟随「首页入口」设置的前台路径。
     */
    function toolcms_front_url(string $path = '/'): string
    {
        $base = toolcms_front_base();
        $path = '/' . ltrim($path, '/');
        if ($path === '/') {
            $url = $base !== '' ? $base : '/';
        } else {
            $url = $base . $path;
        }
        // 站群目录模式：插件可把站内链接统一加上 /prefix，避免分站链接回落到主站。
        $filtered = \plugin\toolcms\app\service\Hook::filter('toolcms.front.url', $url);
        return is_string($filtered) ? $filtered : $url;
    }
}

if (!function_exists('toolcms_home_url')) {
    /**
     * CMS 首页地址：系统设置里首页入口选根域名时返回 /，否则 /app/toolcms
     */
    function toolcms_home_url(): string
    {
        return toolcms_front_url('/');
    }
}

if (!function_exists('toolcms_category_url')) {
    /**
     * 分类栏目地址（支持数组或模型），栏目地址由 routing.category_key 决定
     */
    function toolcms_category_url($category): string
    {
        $slug = trim((string) (is_array($category) ? ($category['slug'] ?? '') : ($category->slug ?? '')));
        $id = is_array($category) ? (int) ($category['id'] ?? 0) : (int) ($category->id ?? 0);
        $domain = trim((string) (is_array($category) ? ($category['domain'] ?? '') : ($category->domain ?? '')));
        $mode = (string) config('plugin.toolcms.routing.category_key', 'slug');
        $key = $mode === 'id' ? (string) $id : $slug;
        if ($key === '') {
            return '/app/toolcms/list?category_id=' . $id;
        }
        $prefix = trim((string) config('plugin.toolcms.routing.category_prefix', ''), '/');
        $url = toolcms_front_url(($prefix !== '' ? '/' . rawurlencode($prefix) : '') . '/' . rawurlencode($key) . '/');
        return \plugin\toolcms\app\service\ContentBinding::url($domain, $url);
    }
}

if (!function_exists('toolcms_field')) {
    /**
     * 读取字段原始值
     * @param string $object global/category/article/tag/comment/user
     * @param int $objectId
     * @param string $name 字段标识
     * @param mixed $default
     * @return mixed
     */
    function toolcms_field(string $object, int $objectId, string $name, $default = null)
    {
        return \plugin\toolcms\app\admin\service\FieldService::value($object, $objectId, $name, $default);
    }
}

if (!function_exists('toolcms_field_model')) {
    /**
     * 读取字段定义
     */
    function toolcms_field_model(string $object, string $name)
    {
        return \plugin\toolcms\app\model\Field::where('object', $object)->where('name', $name)->first();
    }
}

if (!function_exists('toolcms_field_text')) {
    /**
     * 字段的纯文本展示（选择类映射为选项名称，多值用分隔符拼接）
     * @param string $object
     * @param int $objectId
     * @param string $name
     * @param string $default
     * @param string $glue
     * @return string
     */
    function toolcms_field_text(string $object, int $objectId, string $name, string $default = '', string $glue = '、'): string
    {
        $field = toolcms_field_model($object, $name);
        if (!$field) {
            return $default;
        }
        $value = \plugin\toolcms\app\admin\service\FieldService::value($object, $objectId, $name, null);
        if ($value === null || $value === '' || (is_array($value) && !$value)) {
            return $default;
        }
        $map = [];
        foreach ($field->choices() as $choice) {
            $map[(string) $choice['value']] = (string) $choice['label'];
        }
        $render = function ($item) use ($map, $field, $glue) {
            if (is_array($item)) {
                return implode($glue, array_map(function ($sub) use ($map) {
                    return is_array($sub) ? implode(' ', $sub) : (string) ($map[(string) $sub] ?? $sub);
                }, $item));
            }
            $item = (string) $item;
            if ($field->type === 'switch') {
                return $item === '1' ? '是' : '否';
            }
            return $map[$item] ?? $item;
        };
        return is_array($value) ? implode($glue, array_map($render, $value)) : $render($value);
    }
}

if (!function_exists('toolcms_field_html')) {
    /**
     * 字段的 HTML 展示：图片输出 img，文件输出链接，其余输出文本
     */
    function toolcms_field_html(string $object, int $objectId, string $name): string
    {
        $field = toolcms_field_model($object, $name);
        if (!$field) {
            return '';
        }
        $value = \plugin\toolcms\app\admin\service\FieldService::value($object, $objectId, $name, null);
        if ($value === null || $value === '') {
            return '';
        }
        $items = is_array($value) ? $value : [$value];
        $type = (string) $field->type;
        $out = '';
        foreach ($items as $item) {
            if (is_array($item)) {
                $item = implode(' ', $item);
            }
            $item = trim((string) $item);
            if ($item === '') {
                continue;
            }
            $escaped = htmlspecialchars($item, ENT_QUOTES, 'UTF-8');
            if ($type === 'image') {
                $out .= '<img src="' . $escaped . '" alt="" loading="lazy">';
            } elseif ($type === 'file') {
                $out .= '<a href="' . $escaped . '" target="_blank" rel="noopener">' . $escaped . '</a>';
            } else {
                $out .= '<span>' . htmlspecialchars(toolcms_field_text($object, $objectId, $name), ENT_QUOTES, 'UTF-8') . '</span>';
                break;
            }
        }
        return $out;
    }
}

if (!function_exists('toolcms_field_front_types')) {
    /**
     * 前台用户中心支持的编辑类型
     * @return array
     */
    function toolcms_field_front_types(): array
    {
        return \plugin\toolcms\app\admin\service\FieldService::frontendEditableTypes();
    }
}

if (!function_exists('toolcms_field_front_editable')) {
    /**
     * 字段是否允许前台用户编辑
     * @param mixed $field
     * @return bool
     */
    function toolcms_field_front_editable($field): bool
    {
        return $field ? \plugin\toolcms\app\admin\service\FieldService::frontendEditable($field) : false;
    }
}

if (!function_exists('toolcms_field_front_control')) {
    /**
     * 前台用户中心的字段编辑控件（bootstrap 风格，name 统一 f_{字段标识}）
     * @param mixed $field 字段定义
     * @param mixed $value 当前值
     * @return string
     */
    function toolcms_field_front_control($field, $value = null): string
    {
        $type = (string)$field->type;
        $name = 'f_' . (string)$field->name;
        $id = 'toolcms-f-' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$field->name);
        $esc = function ($v) {
            return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        };
        $options = $field->optionsArray();

        if ($type === 'textarea') {
            $text = is_array($value) ? implode("\n", $value) : (string)$value;
            return '<textarea class="form-control" rows="3" id="' . $id . '" name="' . $name . '">' . $esc($text) . '</textarea>';
        }

        if ($type === 'number') {
            $step = isset($options['step']) && $options['step'] !== '' ? (string)$options['step'] : 'any';
            $min = isset($options['min']) && $options['min'] !== '' ? ' min="' . $esc($options['min']) . '"' : '';
            $max = isset($options['max']) && $options['max'] !== '' ? ' max="' . $esc($options['max']) . '"' : '';
            return '<input type="number" class="form-control" id="' . $id . '" name="' . $name . '" value="' . $esc($value) . '" step="' . $esc($step) . '"' . $min . $max . '>';
        }

        if ($type === 'color') {
            $color = trim((string)$value);
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                $color = '#000000';
            }
            return '<input type="color" class="form-control" id="' . $id . '" name="' . $name . '" value="' . $esc($color) . '">';
        }

        if ($type === 'datetime') {
            $datetime = trim((string)$value);
            $timestamp = $datetime === '' ? false : strtotime($datetime);
            if ($timestamp !== false) {
                $datetime = date('Y-m-d\TH:i', $timestamp);
            }
            return '<input type="datetime-local" class="form-control" id="' . $id . '" name="' . $name . '" value="' . $esc($datetime) . '">';
        }

        if ($type === 'switch') {
            $on = (string)$value === '1';
            return '<select class="form-control" id="' . $id . '" name="' . $name . '">'
                . '<option value="1"' . ($on ? ' selected' : '') . '>是</option>'
                . '<option value="0"' . ($on ? '' : ' selected') . '>否</option>'
                . '</select>';
        }

        if ($type === 'slider') {
            $min = isset($options['min']) && $options['min'] !== '' ? $options['min'] : 0;
            $max = isset($options['max']) && $options['max'] !== '' ? $options['max'] : 100;
            $step = isset($options['step']) && $options['step'] !== '' ? $options['step'] : 1;
            $current = $value === null || $value === '' ? $min : $value;
            return '<div class="d-flex align-items-center">'
                . '<input type="range" class="custom-range" id="' . $id . '" name="' . $name . '" min="' . $esc($min) . '" max="' . $esc($max) . '" step="' . $esc($step) . '" value="' . $esc($current) . '" data-toolcms-range="' . $id . '-val">'
                . '<span class="ml-3 text-muted small" id="' . $id . '-val">' . $esc($current) . '</span>'
                . '</div>';
        }

        $choices = $field->choices();
        $values = is_array($value) ? array_map('strval', $value) : ((string)$value === '' ? [] : [(string)$value]);

        if ($type === 'radio') {
            $html = '';
            foreach ($choices as $index => $choice) {
                $checked = in_array((string)$choice['value'], $values, true) ? ' checked' : '';
                $choiceId = $id . '-' . $index;
                $html .= '<div class="custom-control custom-radio mb-1">'
                    . '<input type="radio" class="custom-control-input" id="' . $choiceId . '" name="' . $name . '" value="' . $esc($choice['value']) . '"' . $checked . '>'
                    . '<label class="custom-control-label" for="' . $choiceId . '">' . $esc($choice['label']) . '</label>'
                    . '</div>';
            }
            return $html;
        }

        if ($type === 'checkbox') {
            $html = '<input type="hidden" name="' . $name . '[]" value="">';
            foreach ($choices as $index => $choice) {
                $checked = in_array((string)$choice['value'], $values, true) ? ' checked' : '';
                $choiceId = $id . '-' . $index;
                $html .= '<div class="custom-control custom-checkbox mb-1">'
                    . '<input type="checkbox" class="custom-control-input" id="' . $choiceId . '" name="' . $name . '[]" value="' . $esc($choice['value']) . '"' . $checked . '>'
                    . '<label class="custom-control-label" for="' . $choiceId . '">' . $esc($choice['label']) . '</label>'
                    . '</div>';
            }
            return $html;
        }

        if ($type === 'select') {
            $multiple = $field->isMultiple();
            $html = $multiple ? '<input type="hidden" name="' . $name . '[]" value="">' : '';
            $html .= '<select class="form-control" id="' . $id . '" name="' . $name . ($multiple ? '[]' : '') . '"' . ($multiple ? ' multiple' : '') . '>';
            if (!$multiple) {
                $html .= '<option value="">请选择</option>';
            }
            foreach ($choices as $choice) {
                $selected = in_array((string)$choice['value'], $values, true) ? ' selected' : '';
                $html .= '<option value="' . $esc($choice['value']) . '"' . $selected . '>' . $esc($choice['label']) . '</option>';
            }
            $html .= '</select>';
            return $html;
        }

        return '<input type="text" class="form-control" id="' . $id . '" name="' . $name . '" value="' . $esc($value) . '">';
    }
}

if (!function_exists('user_session_refresh')) {
    /**
     * 取当前登录会员的最新资料（前台主题导航用于渲染头像与昵称）
     *
     * toolcms 主题模板（themes/default、themes/nav 的 layout.blade.php）调用了该函数，
     * 但项目中的 user 插件(1.0.8) 并未提供，这里补充兼容实现：
     * 从会话取会员 uid，回库刷新资料后写回会话，未登录或会员已不存在返回 null。
     *
     * @return array|null
     */
    function user_session_refresh(): ?array
    {
        $sessionUser = session('user');
        if (!is_array($sessionUser) || empty($sessionUser['id'])) {
            return null;
        }

        $uid = (int)$sessionUser['id'];
        $model = 'plugin\\toolcms\\app\\model\\User';
        if (!class_exists($model)) {
            return $sessionUser;
        }

        $user = $model::find($uid);
        $request = request();
        if (!$user) {
            if ($request && $request->session()) {
                $request->session()->delete('user');
            }
            return null;
        }

        $data = $user->toArray();
        unset($data['password'], $data['token']);
        if (empty($data['avatar'])) {
            $data['avatar'] = '/app/toolcms/user-assets/default-avatar.png';
        }
        if (empty($data['nickname'])) {
            $data['nickname'] = (string)($data['username'] ?? '');
        }

        if ($request && $request->session()) {
            $request->session()->set('user', $data);
        }

        return $data;
    }
}
