<?php

namespace plugin\toolcms\app\admin\service;

/**
 * Available types and configuration-item definitions for fields.
 */
class FieldType
{
    /**
     * Target object.
     * @return array
     */
    public static function objects(): array
    {
        return ModelService::fieldObjects();
    }

    /**
     * All field types.
     *
     * options denotes the configuration items this type needs to show on the edit page:
     * choices option list / columns column count / minmax numeric range / ext allowed extensions / source data source.
     *
     * @return array
     */
    public static function all(): array
    {
        return [
            'text' => [
                'label' => '文本框',
                'group' => '基础',
                'desc' => '保存小段文本',
            ],
            'textarea' => [
                'label' => '文本区域',
                'group' => '基础',
                'desc' => '保存大段文本',
            ],
            'datetime' => [
                'label' => '日期时间',
                'group' => '基础',
                'desc' => '日期时间选择器',
            ],
            'image' => [
                'label' => '图片上传',
                'group' => '基础',
                'desc' => '图片上传，支持拖拽上传与多图上传',
                'options' => ['ext', 'multiple'],
            ],
            'file' => [
                'label' => '文件上传',
                'group' => '基础',
                'desc' => '文件上传，支持拖拽上传与多文件上传',
                'options' => ['ext', 'multiple'],
            ],
            'switch' => [
                'label' => '开关',
                'group' => '基础',
                'desc' => '是否启用',
            ],
            'number' => [
                'label' => '数字',
                'group' => '基础',
                'desc' => '保存数字与金额',
                'options' => ['minmax'],
            ],
            'color' => [
                'label' => '颜色',
                'group' => '基础',
                'desc' => '颜色选择器',
            ],
            'textarray' => [
                'label' => '多项文本框',
                'group' => '基础',
                'desc' => '保存多项文本，支持自定义列数',
                'options' => ['columns'],
            ],
            'slider' => [
                'label' => '滑块',
                'group' => '基础',
                'desc' => '滑动选择数值',
                'options' => ['minmax'],
            ],
            'radio' => [
                'label' => '单选框',
                'group' => '基础',
                'desc' => '单选自定义的选项',
                'options' => ['choices'],
            ],
            'checkbox' => [
                'label' => '多选框',
                'group' => '基础',
                'desc' => '多选自定义的选项',
                'options' => ['choices'],
                'multiple' => true,
            ],
            'select' => [
                'label' => '列表框',
                'group' => '基础',
                'desc' => '以列表框形式选择自定义的选项',
                'options' => ['choices'],
            ],
            'transfer' => [
                'label' => '穿梭框',
                'group' => '基础',
                'desc' => '以左右穿梭形式选择自定义的选项',
                'options' => ['choices'],
                'multiple' => true,
            ],
            'password' => [
                'label' => '密码',
                'group' => '基础',
                'desc' => '密码输入框，内容不会在列表中明文展示',
            ],
            'icon' => [
                'label' => '图标',
                'group' => '基础',
                'desc' => '保存 Layui 图标类名，如 layui-icon-home',
            ],
            'rate' => [
                'label' => '评分',
                'group' => '基础',
                'desc' => '星级评分',
                'options' => ['minmax'],
            ],
            'editor' => [
                'label' => '富文本编辑器',
                'group' => '高级',
                'desc' => '使用已启用的编辑器插件编辑 HTML；只有安装并启用编辑器插件后才会显示',
                'options' => ['editor'],
            ],
            'article_transfer' => [
                'label' => '文章穿梭框',
                'group' => '内容',
                'desc' => '以左右穿梭形式选择文章',
                'options' => ['source_article', 'multiple'],
                'multiple' => true,
            ],
            'article_unlimit' => [
                'label' => '文章无限联动框',
                'group' => '内容',
                'desc' => '兼容模式：TOOLCMS 文章为扁平结构，按文章穿梭框选择',
                'options' => ['source_article', 'multiple'],
                'multiple' => true,
            ],
            'article_tree' => [
                'label' => '文章树形列表框',
                'group' => '内容',
                'desc' => '兼容模式：TOOLCMS 文章为扁平结构，按文章穿梭框选择',
                'options' => ['source_article', 'multiple'],
                'multiple' => true,
            ],
            'user' => [
                'label' => '用户选择',
                'group' => '用户',
                'desc' => '选择网站用户',
            ],
            'user_select' => [
                'label' => '用户列表框',
                'group' => '用户',
                'desc' => '以列表框形式选择网站用户',
                'multiple' => true,
            ],
            'user_checkbox' => [
                'label' => '用户多选框',
                'group' => '用户',
                'desc' => '以多选框形式选择网站用户',
                'multiple' => true,
            ],
            'role_select' => [
                'label' => '角色列表框',
                'group' => '用户',
                'desc' => '以列表框形式选择后台角色',
                'multiple' => true,
            ],
            'role_checkbox' => [
                'label' => '角色多选框',
                'group' => '用户',
                'desc' => '以多选框形式选择后台角色',
                'multiple' => true,
            ],
            'channel_select' => [
                'label' => '栏目列表框',
                'group' => '栏目',
                'desc' => '以列表框形式选择网站栏目',
                'multiple' => true,
            ],
            'channel_checkbox' => [
                'label' => '栏目多选框',
                'group' => '栏目',
                'desc' => '以多选框形式选择网站栏目',
                'multiple' => true,
            ],
            'data_transfer' => [
                'label' => '数据穿梭框',
                'group' => '数据',
                'desc' => '以左右穿梭形式选择数据库内容',
                'options' => ['source', 'multiple'],
                'multiple' => true,
            ],
            'data_tree_select' => [
                'label' => '数据树形多选框',
                'group' => '数据',
                'desc' => '以树形目录多选数据库内容',
                'options' => ['source', 'multiple'],
                'multiple' => true,
            ],
            'article' => [
                'label' => '文章选择',
                'group' => '内容',
                'desc' => '从栏目中选择网站文章，配置灵活',
                'options' => ['source_article', 'multiple'],
            ],
            'article_radio' => [
                'label' => '文章单选框',
                'group' => '内容',
                'desc' => '以单选框形式选择文章',
                'options' => ['source_article'],
            ],
            'article_checkbox' => [
                'label' => '文章多选框',
                'group' => '内容',
                'desc' => '以多选框形式选择文章',
                'options' => ['source_article'],
                'multiple' => true,
            ],
            'article_select' => [
                'label' => '文章列表框',
                'group' => '内容',
                'desc' => '以列表框形式选择文章',
                'options' => ['source_article', 'multiple'],
            ],
            'data' => [
                'label' => '数据选择',
                'group' => '数据',
                'desc' => '从数据库中选择内容，配置灵活',
                'options' => ['source', 'multiple'],
            ],
            'data_radio' => [
                'label' => '数据单选框',
                'group' => '数据',
                'desc' => '以单选框形式选择数据库内容',
                'options' => ['source'],
            ],
            'data_checkbox' => [
                'label' => '数据多选框',
                'group' => '数据',
                'desc' => '以多选框形式选择数据库内容',
                'options' => ['source'],
                'multiple' => true,
            ],
            'data_select' => [
                'label' => '数据列表框',
                'group' => '数据',
                'desc' => '以列表框形式选择数据库内容',
                'options' => ['source', 'multiple'],
            ],
            'data_cascade' => [
                'label' => '数据多级联动框',
                'group' => '数据',
                'desc' => '多表间联动选择数据',
                'options' => ['source', 'levels'],
            ],
            'data_linkage' => [
                'label' => '数据无限联动框',
                'group' => '数据',
                'desc' => '类似于省市区联动选择',
                'options' => ['source', 'levels'],
            ],
            'data_tree' => [
                'label' => '数据树形列表框',
                'group' => '数据',
                'desc' => '以树形目录选择数据内容',
                'options' => ['source', 'multiple'],
                'multiple' => true,
            ],
        ];
    }

    /**
     * Type name.
     * @param string $type
     * @return string
     */
    public static function label(string $type): string
    {
        $all = self::all();
        return $all[$type]['label'] ?? $type;
    }

    /**
     * Whether this is a multi-value type.
     * @param string $type
     * @return bool
     */
    public static function isMultipleByType(string $type): bool
    {
        $all = self::all();
        return (bool)($all[$type]['multiple'] ?? false);
    }

    /**
     * Whether this type uses a data source.
     * @param string $type
     * @return bool
     */
    public static function usesSource(string $type): bool
    {
        return str_starts_with($type, 'article') || str_starts_with($type, 'data');
    }

    /**
     * Group by category, used for the type dropdown.
     * @return array
     */
    public static function grouped(): array
    {
        $groups = [];
        $hasEditors = EditorManager::hasEditors();
        foreach (self::all() as $key => $info) {
            // The rich-text editor type is provided by a plugin; it is not shown when no editor plugin is enabled.
            if ($key === 'editor' && !$hasEditors) {
                continue;
            }
            $groups[$info['group']][] = ['value' => $key, 'label' => $info['label'], 'desc' => $info['desc']];
        }
        return $groups;
    }
}


