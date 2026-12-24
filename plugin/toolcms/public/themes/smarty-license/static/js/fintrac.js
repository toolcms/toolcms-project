function searchMsb() {
	var keyword = document.getElementById('searchInput').value.trim();
	var status = document.getElementById('statusFilter').value;
	
	if (!keyword && !status) {
		alert('请输入关键词或选择状态进行查询');
		return;
	}
	
	if (keyword && keyword.length < 2) {
		alert('关键词至少输入2个字符');
		return;
	}
	
	var url = '/fintrac/';
	if (keyword && status) {
		url += 'search/' + encodeURIComponent(keyword) + '/status/' + status + '/';
	} else if (keyword) {
		url += 'search/' + encodeURIComponent(keyword) + '/';
	} else if (status) {
		url += 'status/' + status + '/';
	}
	
	window.location.href = url;
}

// 回车触发搜索
document.addEventListener('DOMContentLoaded', function() {
	var input = document.getElementById('searchInput');
	if (input) {
		input.addEventListener('keydown', function(e) {
			if (e.keyCode === 13) {
				searchMsb();
			}
		});
	}
});

// 首页自动搜索（从伪静态 URL 读取参数）
document.addEventListener('DOMContentLoaded', function() {
	var path = window.location.pathname;
	var keyword = '';
	var status = '';
	
	// 匹配 /fintrac/search/keyword/status/status/
	var match = path.match(/\/fintrac\/search\/([^\/]+)\/status\/([^\/]+)\//);
	if (match) {
		keyword = decodeURIComponent(match[1]);
		status = decodeURIComponent(match[2]);
	}
	// 匹配 /fintrac/search/keyword/
	else {
		var match = path.match(/\/fintrac\/search\/([^\/]+)\//);
		if (match) {
			keyword = decodeURIComponent(match[1]);
		}
	}
	// 匹配 /fintrac/status/status/
	if (!keyword && !status) {
		var match = path.match(/\/fintrac\/status\/([^\/]+)\//);
		if (match) {
			status = decodeURIComponent(match[1]);
		}
	}
	
	// 如果是首页，不做自动搜索（首页显示统计和推荐）
	if (path === '/fintrac/' || path === '/fintrac/index.php') {
		return;
	}
	
	if (!keyword && !status) return;
	
	if (keyword) {
		var input = document.getElementById('searchInput');
		if (input) input.value = keyword;
	}
	if (status) {
		var select = document.getElementById('statusFilter');
		if (select) select.value = status;
	}
	
	var params = [];
	if (keyword) params.push('keyword=' + encodeURIComponent(keyword));
	if (status) params.push('status=' + encodeURIComponent(status));
	
	var url = '/fintrac/api/?' + params.join('&');
	
	var list = document.getElementById('fintracList');
	if (!list) return;
	
	list.innerHTML = '<div class="search-loading">⏳ 查询中...</div>';
	
	fetch(url)
		.then(function(res) { return res.json(); })
		.then(function(res) {
			if (res.total === 0) {
				list.innerHTML = '<div class="no-result">📭 未找到匹配的机构，请尝试其他关键词</div>';
				return;
			}
			var html = '<div class="search-result-header">🔍 共找到 <strong>' + res.total + '</strong> 家相关机构</div>';
			html += '<div class="fintrac-grid">';
			for (var i = 0; i < res.data.length; i++) {
				var item = res.data[i];
				var statusClass = (item.status || '-').toLowerCase();
				var urlId = item.fintrac_number;
				html += '<a href="/fintrac/' + urlId + '.html" class="fintrac-item">';
				html += '<div class="fintrac-item-header">';
				html += '<span class="fintrac-status status-' + statusClass + '">' + (item.status || '-') + '</span>';
				html += '<span class="fintrac-number">' + (item.fintrac_number || '-') + '</span>';
				html += '</div>';
				html += '<div class="fintrac-item-name">' + (item.legal_name || '-') + '</div>';
				html += '<div class="fintrac-item-sub">' + (item.services || '-') + '</div>';
				html += '<div class="fintrac-item-footer">';
				html += '<span>📍 ' + (item.jurisdiction || '-') + '</span>';
				html += '<span>📅 ' + (item.approval_date || '-') + '</span>';
				html += '</div>';
				html += '</a>';
			}
			html += '</div>';
			list.innerHTML = html;
		})
		.catch(function(err) {
			list.innerHTML = '<div class="no-result">❌ 查询失败，请刷新重试</div>';
		});
});