<?php

namespace plugin\toolcms\app\service;

/**
 * Han-character to pinyin slug conversion.
 *
 * The character table comes from data/chars.php of overtrue/pinyin (MIT License,
 * see app/library/pinyin/LICENSE); only the first reading is used and conversion is per character.
 * It does not depend on the intl/iconv extensions and introduces no Composer dependency.
 */
class PinyinHelper
{
    /**
     * @var array<string, array<int, string>>|null
     */
    private static ?array $chars = null;

    /**
     * Convert a title into a pinyin URL slug.
     *
     * English letters and digits are kept; each Han character uses its first reading; spaces and punctuation collapse to -.
     */
    public static function slug(string $text, int $max = 100): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $parts = [];
        foreach (mb_str_split(mb_strtolower($text)) as $char) {
            if (preg_match('/[a-z0-9]/u', $char)) {
                $parts[] = $char;
                continue;
            }
            if (preg_match('/[\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{F900}-\x{FAFF}]/u', $char)) {
                $pinyin = static::chars()[$char][0] ?? '';
                if ($pinyin !== '') {
                    $parts[] = static::stripTone($pinyin) . '-';
                    continue;
                }
                // Rare characters missing from the table are kept as-is to avoid generating an empty slug.
                $parts[] = $char;
                continue;
            }
            // Spaces, punctuation and other symbols are treated as separators.
            $parts[] = '-';
        }

        $slug = implode('', $parts);
        $slug = preg_replace('/[^a-z0-9\p{Han}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{F900}-\x{FAFF}]+/u', '-', $slug);
        $slug = preg_replace('/-{2,}/', '-', (string)$slug);
        $slug = trim((string)$slug, '-_');
        if ($slug === '' || ctype_digit($slug)) {
            $slug = 'article-' . substr(md5($text), 0, 8);
        }
        if ($max > 0 && mb_strlen($slug) > $max) {
            $cut = mb_substr($slug, 0, $max);
            $pos = mb_strrpos($cut, '-');
            if ($pos !== false && $pos > 0) {
                $cut = mb_substr($cut, 0, $pos);
            }
            $slug = trim($cut, '-_');
            if ($slug === '') {
                $slug = 'article-' . substr(md5($text), 0, 8);
            }
        }
        return $slug;
    }

    /**
     * Load the character table only once.
     *
     * @return array<string, array<int, string>>
     */
    private static function chars(): array
    {
        if (self::$chars === null) {
            self::$chars = require __DIR__ . '/../library/pinyin/chars.php';
        }
        return self::$chars;
    }

    /**
     * Strip pinyin tone marks; normalize ü to v.
     */
    private static function stripTone(string $pinyin): string
    {
        static $map = [
            'ā' => 'a', 'á' => 'a', 'ǎ' => 'a', 'à' => 'a',
            'ē' => 'e', 'é' => 'e', 'ě' => 'e', 'è' => 'e',
            'ī' => 'i', 'í' => 'i', 'ǐ' => 'i', 'ì' => 'i',
            'ō' => 'o', 'ó' => 'o', 'ǒ' => 'o', 'ò' => 'o',
            'ū' => 'u', 'ú' => 'u', 'ǔ' => 'u', 'ù' => 'u',
            'ǖ' => 'v', 'ǘ' => 'v', 'ǚ' => 'v', 'ǜ' => 'v',
            'ü' => 'v', 'ń' => 'n', 'ň' => 'n', 'ǹ' => 'n',
            'ḿ' => 'm',
        ];
        return strtr($pinyin, $map);
    }
}
