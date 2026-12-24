/**
 * 1CMS 报价查询 - 搜索功能
 * 需要页面中定义 window.codeMap 变量
 */

function searchCountry() {
    var input = document.getElementById('searchInput');
    var keyword = input.value.trim();
    if (!keyword) {
        alert('请输入国家/州份名称或代码，如：CA、德州、新加坡');
        return;
    }

    // 从全局变量获取数据映射
    var codeMap = window.codeMap || {};
    var key = keyword.toLowerCase();

    if (codeMap[key]) {
        window.location.href = '/price/' + codeMap[key] + '/';
    } else {
        // 尝试模糊匹配
        var matches = [];
        for (var k in codeMap) {
            if (k.indexOf(key) !== -1 || key.indexOf(k) !== -1) {
                matches.push(codeMap[k]);
            }
        }
        if (matches.length === 1) {
            window.location.href = '/price/' + matches[0] + '/';
        } else if (matches.length > 1) {
            window.location.href = '/price/' + matches[0] + '/';
        } else {
            alert('未找到 "' + keyword + '" 的报价信息，请尝试输入州代码（如 CA、WY）或国家名称。');
        }
    }
}

// 支持回车键搜索
document.addEventListener('DOMContentLoaded', function() {
    var input = document.getElementById('searchInput');
    if (input) {
        input.addEventListener('keydown', function(e) {
            if (e.keyCode === 13) {
                searchCountry();
            }
        });
    }
});