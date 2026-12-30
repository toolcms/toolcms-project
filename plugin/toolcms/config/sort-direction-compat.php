<?php

/**
 * PHP 8.6 compatibility shim: provides the global SortDirection enum for PHP 8.1-8.5.
 *
 * The default argument of illuminate/database 13.x orderBy() uses SortDirection.
 * If symfony/polyfill-php86 is not installed in production, calling orderBy('field')
 * throws "Class 'SortDirection' not found" while resolving the default argument.
 *
 * This only defines a minimal enum when the class is missing; if the polyfill is
 * installed or the native PHP 8.6 enum is used, it is skipped to avoid duplicate declarations.
 */

if (!enum_exists('SortDirection')) {
    enum SortDirection
    {
        case Ascending;
        case Descending;
    }
}
