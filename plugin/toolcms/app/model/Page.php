<?php

namespace plugin\toolcms\app\model;

use plugin\toolcms\app\service\ContentBinding;
use support\Model;

/**
 * Single-page model (standalone pages such as About Us and Contact)
 *
 * @property integer $id
 * @property string $title
 * @property string $slug
 * @property string|null $theme Single-page template; empty follows the theme default
 * @property string|null $domain Bound domain or URL; empty follows the site
 * @property string $content
 * @property string $summary
 * @property integer $status 0 hidden 1 visible
 * @property integer $sort Sort value
 * @property string $seo_title
 * @property string $seo_keywords
 * @property string $seo_description
 * @property integer $type 1.Markdown 2.HTML
 * @property string $created_at
 * @property string $updated_at
 */
class Page extends Model
{
    /**
     * @var string
     */
    protected $connection = 'mysql';

    /**
     * @var string
     */
    protected $table = 'toolcms_pages';

    /**
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * Front-end URL for a single page: shares the suffix with articles; when the home entry is on the root domain it outputs /{alias}.html, otherwise /app/toolcms/{alias}.html
     * @return string
     */
    public function link(): string
    {
        $key = ($this->slug ?? '') !== '' ? (string) $this->slug : (string) $this->id;
        $routing = (array) config('plugin.toolcms.routing', []);
        $suffix = (string) ($routing['article_suffix'] ?? '.html');
        $url = toolcms_front_url('/' . rawurlencode($key) . $suffix);
        return ContentBinding::url((string) ($this->domain ?? ''), $url);
    }
}
