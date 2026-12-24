// 详情页 Markdown 渲染：toolcms 的 type=1 文章按 Markdown 存储，
// 服务端不做解析，这里沿用默认主题的客户端方案（marked）。
document.addEventListener('DOMContentLoaded', function () {
    var nodes = document.querySelectorAll('.markdown-content[data-content]');
    if (!nodes.length) return;
    var render = function (text) {
        if (window.marked) {
            return window.marked.parse ? window.marked.parse(text) : window.marked(text);
        }
        return text;
    };
    Array.prototype.forEach.call(nodes, function (el) {
        el.innerHTML = render(el.getAttribute('data-content') || '');
    });
    if (window.ViewImage && typeof window.ViewImage.listen === 'function') {
        window.ViewImage.listen('.markdown-content img');
    }
});
