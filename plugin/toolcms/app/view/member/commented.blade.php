@extends('member/layout')

@section('title', '我的评论')
@section('content')
<div class="page-head">
    <h1>我的评论</h1>
    <p>共 {{ $articles->total() }} 条评论。</p>
</div>
@if($articles->count() > 0)
    <div class="list">
        @foreach($articles as $item)
        <div class="list-row">
            <div>
                <a href="{{ $item->article?->link() ?? '/app/toolcms' }}">{{ $item->article->title ?? '内容已删除' }}</a>
                <div class="excerpt">{{ \Illuminate\Support\Str::limit(strip_tags((string)$item->content), 80) }}</div>
            </div>
            <time class="num">{{ date('Y-m-d H:i', strtotime($item->created_at)) }}</time>
        </div>
        @endforeach
    </div>
    <div class="pager">{{ $paginator }}</div>
@else
    <div class="empty">
        <div>还没有发表评论</div>
        <a href="/app/toolcms">阅读文章并参与讨论</a>
    </div>
@endif
@endsection
