@extends($themeBase . '/layout', ['plugin' => 'toolcms'])

@section('title', (($page['seo_title'] ?? '') ?: ($page['title'] ?? '单页')) . ' - CMS系统')

@section('additional-styles')
    <style>
        .page-title {
            margin: 0 0 8px;
            font-size: 1.6rem;
            font-weight: 700;
            color: #2b2e4a;
        }
        .page-meta {
            font-size: 0.85rem;
            color: #6b7280;
            margin-bottom: 24px;
        }
        .page-content {
            line-height: 1.8;
            font-size: 1.05rem;
        }
        .page-content img {
            max-width: 100%;
            height: auto;
            margin: 10px 0;
        }
        .page-empty {
            padding: 32px 0;
            color: #6b7280;
        }
    </style>
@endsection

@section('content')
    <div class="card p-4">
        <h1 class="page-title">{{ $page['title'] ?? '' }}</h1>
        <div class="page-meta">
            @if (!empty($page['updated_at']))
                更新于 {{ $page['updated_at'] }}
            @endif
        </div>

        <div class="page-content markdown-body">
            @if (trim((string)($page['content'] ?? '')) === '')
                <p class="page-empty mb-0">此页面暂无内容。</p>
            @elseif ((int)($page['type'] ?? 1) === 1)
                <div class="markdown-content" data-content="{{ $page['content'] }}"></div>
            @else
                {!! $page['content'] !!}
            @endif
        </div>

        @if (!empty($pageFieldRows))
            <dl class="row mt-4 mb-0 small">
                @foreach ($pageFieldRows as $row)
                    <dt class="col-sm-2 text-muted font-weight-normal">{{ $row['label'] }}</dt>
                    <dd class="col-sm-10 mb-2">
                        @if (in_array($row['type'], ['image', 'file'], true))
                            {!! $row['html'] !!}
                        @else
                            {{ $row['text'] }}
                        @endif
                    </dd>
                @endforeach
            </dl>
        @endif
    </div>
@endsection

@section('sidebar')
    <div class="card mb-4">
        <div class="card-header bg-white">
            <h5 class="mb-0">页面信息</h5>
        </div>
        <div class="card-body">
            <p class="mb-2"><strong>页面：</strong>{{ $page['title'] ?? '' }}</p>
            @if (!empty($page['seo_keywords']))
                <p class="mb-2"><strong>关键词：</strong>{{ $page['seo_keywords'] }}</p>
            @endif
            @if (!empty($page['seo_description']))
                <p class="mb-0"><strong>描述：</strong>{{ $page['seo_description'] }}</p>
            @endif
        </div>
    </div>
    @parent
@endsection
