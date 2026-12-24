// smarty-default 主题脚本：把 data-content 里的 Markdown 渲染进页面
(function () {
    function render() {
        if (typeof marked === 'undefined') {
            return;
        }
        var blocks = document.querySelectorAll('.markdown-content');
        for (var i = 0; i < blocks.length; i++) {
            var el = blocks[i];
            var raw = el.getAttribute('data-content');
            if (!raw) {
                continue;
            }
            el.innerHTML = marked.parse(raw);
            if (typeof hljs !== 'undefined') {
                var codes = el.querySelectorAll('pre code');
                for (var j = 0; j < codes.length; j++) {
                    hljs.highlightElement(codes[j]);
                }
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', render);
    } else {
        render();
    }
})();
