@php($article = $article ?? null)
@php($tagText = $tagText ?? '')
@php($thumb = $article->thumb ?? '')
@php($nativeStatus = \plugin\toolcms\app\admin\service\FieldService::nativeFormStatus('article'))
@php($nativeRequired = \plugin\toolcms\app\admin\service\FieldService::nativeFormRequired('article'))
@php($formEnabled = function ($name) use ($nativeStatus) { return (int)($nativeStatus[$name] ?? 1) === 1; })
@php($isRequired = function ($name) use ($nativeRequired) { return (int)($nativeRequired[$name] ?? 0) === 1; })
@if($formEnabled('title'))
<div class="layui-form-item">
    <label class="layui-form-label">文章标题 @if($isRequired('title'))<span style="color:#ff5722;">*</span>@endif</label>
    <div class="layui-input-block">
        <input type="text" name="title" value="{{ $article->title ?? '' }}" @if($isRequired('title')) lay-verify="required" @endif
               placeholder="请输入文章标题" autocomplete="off" class="layui-input">
    </div>
</div>
@endif
@if($formEnabled('slug'))
<div class="layui-form-item">
    <label class="layui-form-label">URL 别名</label>
    <div class="layui-input-block">
        <input type="text" name="slug" value="{{ $article->slug ?? '' }}" placeholder="留空自动用标题生成，如 my-article"
               autocomplete="off" class="layui-input">
        <div class="layui-form-mid layui-word-aux" style="font-weight:400;">文章链接：按站点「首页入口」与「文章路径」规则自动生成，无需手填前缀</div>
    </div>
</div>
@endif
@if($formEnabled('theme'))
<div class="layui-form-item">
    <label class="layui-form-label">内容模板</label>
    <div class="layui-input-block">
        <input type="text" name="theme" value="{{ $article->theme ?? '' }}" placeholder="留空使用主题默认 article 模板"
               autocomplete="off" class="layui-input">
        <div class="layui-form-mid layui-word-aux" style="font-weight:400;">可填当前主题内的模板名（不含 .php），例如 article-special；也可直接填已安装主题目录名，整页切换该主题</div>
    </div>
</div>
@endif
@if($formEnabled('domain'))
<div class="layui-form-item">
    <label class="layui-form-label">绑定域名 / URL</label>
    <div class="layui-input-block">
        <input type="text" name="domain" value="{{ $article->domain ?? '' }}" placeholder="留空跟随站点，例如 example.com 或 https://example.com/landing"
               autocomplete="off" class="layui-input">
        <div class="layui-form-mid layui-word-aux" style="font-weight:400;">只影响这篇文章的对外链接与 canonical，原路径仍可访问；留空时继承所属栏目的绑定域名</div>
    </div>
</div>
@endif
@if($formEnabled('category_id'))
<div class="layui-form-item">
    <label class="layui-form-label">所属分类 @if($isRequired('category_id'))<span style="color:#ff5722;">*</span>@endif</label>
    <div class="layui-input-block">
        <select name="category_id" @if($isRequired('category_id')) lay-verify="required" @endif>
            <option value="">请选择分类</option>
            @foreach ($categoryOptions as $option)
                <option value="{{ $option['id'] }}" @if (($article->category_id ?? '') == $option['id']) selected @endif>{{ str_repeat('　', $option['depth']) }}@if ($option['depth'] > 0)├─ @endif{{ $option['name'] }}</option>
            @endforeach
        </select>
    </div>
</div>
@endif
@if($formEnabled('user_id'))
<div class="layui-form-item">
    <label class="layui-form-label">发布者</label>
    <div class="layui-input-block">
        <select name="user_id">
            @foreach (($authors ?? []) as $author)
                <option value="{{ $author->id }}" @if ((int)($article->user_id ?? 0) === (int)$author->id) selected @endif>{{ $author->username }}</option>
            @endforeach
        </select>
    </div>
</div>
@endif
@if($formEnabled('summary'))
<div class="layui-form-item">
    <label class="layui-form-label">文章摘要</label>
    <div class="layui-input-block">
        <textarea name="summary" placeholder="请输入文章摘要" class="layui-textarea">{{ $article->summary ?? '' }}</textarea>
    </div>
</div>
@endif
@if($formEnabled('thumb'))
<div class="layui-form-item">
    <label class="layui-form-label">缩略图</label>
    <div class="layui-input-block">
        <img id="thumb-preview" src="{{ $thumb }}" style="height:100px; max-width:200px; object-fit:cover; border:1px solid #e6e6e6; border-radius:4px; margin-bottom:8px; @if ($thumb === '') display:none; @endif"/>
        <input type="text" style="display:none" name="thumb" id="thumb" value="{{ $thumb }}" />
        <button type="button" class="pear-btn pear-btn-primary pear-btn-sm" id="thumb-upload">
            <i class="layui-icon layui-icon-upload"></i>上传图片
        </button>
        {!! \plugin\toolcms\app\service\Hook::filter('toolcms.admin.upload.extra', '', null, 'image', 'thumb', 'thumb', false) !!}
    </div>
</div>
@endif
@if($formEnabled('content'))
<div class="layui-form-item">
    <label class="layui-form-label">文章内容 @if($isRequired('content'))<span style="color:#ff5722;">*</span>@endif</label>
    <div class="layui-input-block">
        {!! \plugin\toolcms\app\admin\service\EditorManager::renderEditor('content', (string)($article->content ?? ''), ['id' => 'editor', 'editor' => $contentEditor['name']]) !!}
    </div>
</div>
@endif
@if($formEnabled('tags'))
<div class="layui-form-item">
    <label class="layui-form-label">标签 @if($isRequired('tags'))<span style="color:#ff5722;">*</span>@endif</label>
    <div class="layui-input-block">
        <input type="text" name="tags" value="{{ $tagText ?? '' }}" @if($isRequired('tags')) lay-verify="required" @endif
               placeholder="输入标签，用空格分隔，例如：PHP WebMan Laravel" autocomplete="off" class="layui-input">
        <div class="layui-form-mid layui-word-aux" style="font-weight:400;">多个标签用空格或逗号分隔，不存在的标签会自动创建</div>
    </div>
</div>
@endif
@if($formEnabled('views'))
<div class="layui-form-item">
    <label class="layui-form-label">浏览量</label>
    <div class="layui-input-block">
        <input type="number" name="views" value="{{ $article->views ?? '' }}" placeholder="留空按默认值规则填充，未设置则为 0"
               autocomplete="off" class="layui-input">
    </div>
</div>
@endif
@if($formEnabled('likes'))
<div class="layui-form-item">
    <label class="layui-form-label">点赞数</label>
    <div class="layui-input-block">
        <input type="number" name="likes" value="{{ $article->likes ?? '' }}" placeholder="留空按默认值规则填充，未设置则为 0"
               autocomplete="off" class="layui-input">
    </div>
</div>
@endif
@if($formEnabled('seo_title'))
<div class="layui-form-item">
    <label class="layui-form-label">SEO标题</label>
    <div class="layui-input-block">
        <input type="text" name="seo_title" value="{{ $article->seo_title ?? '' }}" placeholder="请输入SEO标题"
               autocomplete="off" class="layui-input">
    </div>
</div>
@endif
@if($formEnabled('seo_keywords'))
<div class="layui-form-item">
    <label class="layui-form-label">SEO关键词</label>
    <div class="layui-input-block">
        <input type="text" name="seo_keywords" value="{{ $article->seo_keywords ?? '' }}"
               placeholder="请输入SEO关键词，用英文逗号分隔" autocomplete="off" class="layui-input">
    </div>
</div>
@endif
@if($formEnabled('seo_description'))
<div class="layui-form-item">
    <label class="layui-form-label">SEO描述</label>
    <div class="layui-input-block">
        <textarea name="seo_description" placeholder="请输入SEO描述" class="layui-textarea">{{ $article->seo_description ?? '' }}</textarea>
    </div>
</div>
@endif
@if($formEnabled('sort'))
<div class="layui-form-item">
    <label class="layui-form-label">排序值</label>
    <div class="layui-input-block">
        <input type="number" name="sort" value="{{ $article->sort ?? 0 }}" placeholder="数值越大越靠前"
               autocomplete="off" class="layui-input">
    </div>
</div>
@endif
@if($formEnabled('type'))
<div class="layui-form-item">
    <label class="layui-form-label">文章类型</label>
    <div class="layui-input-block">
        @if(!empty($contentEditor['has_editor']) && empty($contentEditor['is_markdown']))
        <input type="radio" name="type" value="1" title="Markdown" disabled>
        <input type="radio" name="type" value="2" title="HTML" checked>
        <div class="layui-word-aux" style="margin-top:4px;">当前使用 {{ $contentEditor['title'] }}，内容按 HTML 保存</div>
        @else
        <input type="radio" name="type" value="1" title="Markdown" @if (($article->type ?? 1) == 1) checked @endif>
        <input type="radio" name="type" value="2" title="HTML" @if (($article->type ?? 1) == 2) checked @endif>
        @endif
    </div>
</div>
@endif
@if($formEnabled('is_top'))
<div class="layui-form-item">
    <label class="layui-form-label">置顶</label>
    <div class="layui-input-block">
        <input type="checkbox" name="is_top" value="1" lay-skin="switch" lay-text="是|否"
               @if (!empty($article->is_top)) checked @endif>
    </div>
</div>
@endif
@if($formEnabled('is_recommend'))
<div class="layui-form-item">
    <label class="layui-form-label">推荐</label>
    <div class="layui-input-block">
        <input type="checkbox" name="is_recommend" value="1" lay-skin="switch" lay-text="是|否"
               @if (!empty($article->is_recommend)) checked @endif>
    </div>
</div>
@endif
@if($formEnabled('status'))
<div class="layui-form-item">
    <label class="layui-form-label">状态</label>
    <div class="layui-input-block">
        <input type="checkbox" name="status" value="1" lay-skin="switch" lay-text="显示|隐藏"
               @if (($article->status ?? 1)) checked @endif>
    </div>
</div>
@endif
@if($formEnabled('id'))
<div class="layui-form-item">
    <label class="layui-form-label">文章 ID</label>
    <div class="layui-input-block">
        <input type="text" value="{{ $article->id ?? '保存后自动生成' }}" readonly class="layui-input layui-disabled">
    </div>
</div>
@endif
@if($formEnabled('created_at'))
<div class="layui-form-item">
    <label class="layui-form-label">创建时间</label>
    <div class="layui-input-block">
        <input type="text" name="created_at" value="{{ isset($article) && $article && $article->created_at ? $article->created_at : date('Y-m-d H:i:s') }}" placeholder="YYYY-MM-DD HH:MM:SS" autocomplete="off" class="layui-input">
    </div>
</div>
@endif
@if($formEnabled('updated_at'))
<div class="layui-form-item">
    <label class="layui-form-label">更新时间</label>
    <div class="layui-input-block">
        <input type="text" name="updated_at" value="{{ isset($article) && $article && $article->updated_at ? $article->updated_at : date('Y-m-d H:i:s') }}" placeholder="YYYY-MM-DD HH:MM:SS" autocomplete="off" class="layui-input">
    </div>
</div>
@endif
