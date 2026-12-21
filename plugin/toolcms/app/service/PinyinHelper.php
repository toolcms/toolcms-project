<?php

namespace plugin\toolcms\app\service;

/**
 * 汉字转拼音别名
 *
 * 字符表来自 overtrue/pinyin 的 data/chars.php（MIT License，
 * 见 app/library/pinyin/LICENSE），只取第一个读音，按字转换，
 * 不依赖 intl/iconv 扩展，也不引入 Composer 依赖。
 */
class PinyinHelper
{
    /**
     * @var array<string, array<int, string>>|null
     */
    private static ?array $chars = null;

    /**
     * 把标题转成拼音 URL 别名
     *
     * 保留英文、数字；汉字取第一个读音；空格和标点折叠为 -。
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
                // 字符表没有收录的生僻字，保留原字，避免生成空别名
                $parts[] = $char;
                continue;
            }
            // 空格、标点、其它符号作为分隔符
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
     * 读取字符表，只加载一次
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
     * 去掉拼音声调符号，ü 统一为 v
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
