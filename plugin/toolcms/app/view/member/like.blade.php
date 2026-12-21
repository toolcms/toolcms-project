@extends('member/layout')

@section('title', '我的收藏')
@section('content')
<div class="page-head">
    <h1>我的收藏</h1>
    <p>共 {{ $articles->total() }} 篇收藏内容。</p>
</div>
@if($articles->count() > 0)
    <div class="list">
        @foreach($articles as $item)
        <div class="list-row">
            <a href="{{ $item->article?->link() ?? '/app/toolcms' }}">{{ $item->article->title ?? '内容已删除' }}</a>
            <time class="num">{{ date('Y-m-d H:i', strtotime($item->created_at)) }}</time>
        </div>
        @endforeach
    </div>
    <div class="pager">{{ $paginator }}</div>
@else
    <div class="empty">
        <div>还没有收藏内容</div>
        <a href="/app/toolcms">浏览站点文章</a>
    </div>
@endif
@endsection
