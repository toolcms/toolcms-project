<?php

namespace plugin\toolcms\app\model;

use plugin\toolcms\app\service\ContentBinding;
use support\Model;

/**
 * 单页模型（关于我们、联系方式等独立页面）
 *
 * @property integer $id
 * @property string $title
 * @property string $slug
 * @property string|null $theme 单页模板，留空跟随主题默认
 * @property string|null $domain 绑定域名或 URL，留空跟随站点
 * @property string $content
 * @property string $summary
 * @property integer $status 0隐藏 1显示
 * @property integer $sort 排序值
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
     * 单页前台链接：与文章共用后缀，首页入口在根域名时输出 /别名.html，否则 /app/toolcms/别名.html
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
