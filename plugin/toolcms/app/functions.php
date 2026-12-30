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
     * Front-end content URL prefix: empty when the home entry is the root domain, otherwise /app/toolcms.
     * All external article, column, tag, single-page, author and search links must go through here.
     */
    function toolcms_front_base(): string
    {
        return config('plugin.toolcms.routing.home_mode', 'app') === 'root' ? '' : '/app/toolcms';
    }
}

if (!function_exists('toolcms_front_url')) {
    /**
     * Build a front-end path that follows the "home entry" setting.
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
        // Site-group directory mode: plugins can uniformly prefix in-site links with /prefix so subsite links do not fall back to the main site.
        $filtered = \plugin\toolcms\app\service\Hook::filter('toolcms.front.url', $url);
        return is_string($filtered) ? $filtered : $url;
    }
}

if (!function_exists('toolcms_home_url')) {
    /**
     * CMS home URL: returns / when the home entry is set to the root domain in system settings, otherwise /app/toolcms
     */
    function toolcms_home_url(): string
    {
        return toolcms_front_url('/');
    }
}

if (!function_exists('toolcms_category_url')) {
    /**
     * Category column URL (accepts array or model); the column URL is determined by routing.category_key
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
     * Read the raw value of a field
     * @param string $object global/category/article/tag/comment/user
     * @param int $objectId
     * @param string $name Field key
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
     * Read the field definition
     */
    function toolcms_field_model(string $object, string $name)
    {
        return \plugin\toolcms\app\model\Field::where('object', $object)->where('name', $name)->first();
    }
}

if (!function_exists('toolcms_field_text')) {
    /**
     * Plain-text rendering of a field (select types map to option names; multi-values joined with a separator)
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
     * HTML rendering of a field: images output as img, files as a link, everything else as text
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
     * Edit types supported by the front-end user center
     * @return array
     */
    function toolcms_field_front_types(): array
    {
        return \plugin\toolcms\app\admin\service\FieldService::frontendEditableTypes();
    }
}

if (!function_exists('toolcms_field_front_editable')) {
    /**
     * Whether the field allows front-end user editing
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
     * Field edit control for the front-end user center (bootstrap style; the name is uniformly f_{field_key})
     * @param mixed $field Field definition
     * @param mixed $value Current value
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
     * Get the latest profile of the currently logged-in member (used by the front-end theme nav to render avatar and nickname)
     *
     * The toolcms theme templates (layout.blade.php of themes/default and themes/nav) call this function,
     * but the user plugin (1.0.8) in the project does not provide it, so a compatibility implementation is added here:
     * read the member uid from the session, refresh the profile from the DB and write it back to the session; returns null when not logged in or the member no longer exists.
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
