<?php

/**
 * PHP 8.6 兼容垫片：为 PHP 8.1-8.5 提供全局 SortDirection 枚举。
 *
 * illuminate/database 13.x 的 orderBy() 默认参数使用了 SortDirection，
 * 如果生产环境没有安装 symfony/polyfill-php86，调用 orderBy('field')
 * 就会在解析默认参数时抛出 Class "SortDirection" not found。
 *
 * 这里只在类不存在时补一个最小枚举；如果已经安装了 polyfill 或使用
 * PHP 8.6 原生枚举，则直接跳过，不会重复声明。
 */

if (!enum_exists('SortDirection')) {
    enum SortDirection
    {
        case Ascending;
        case Descending;
    }
}
