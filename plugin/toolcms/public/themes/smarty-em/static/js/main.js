/**
 * Memo Theme - Main JavaScript
 * 包含：主题切换、搜索框聚焦、文章目录生成、表格美化、评论回复、验证码刷新
 */

// ==================== 主题切换 ====================
function updateThemeBtn() {
    var isDark = localStorage.getItem('data-bs-theme') === 'dark';
    document.querySelectorAll('#bd-theme').forEach(function (el) {
        var icon = el.querySelector('i');
        if (icon) {
            icon.classList.remove('ri-sun-line', 'ri-moon-line');
            icon.classList.add(isDark ? 'ri-moon-line' : 'ri-sun-line');
        }
        var span = el.querySelector('span');
        if (span) {
            span.textContent = isDark
                ? (el.getAttribute('data-dark-label') || '亮色')
                : (el.getAttribute('data-light-label') || '浅色');
        }
    });
}

function changeBsTheme() {
    var dataBsTheme = localStorage.getItem('data-bs-theme')
    if ('light' == dataBsTheme) {
        dataBsTheme = 'dark'
    } else {
        dataBsTheme = 'light'
    }
    document.documentElement.setAttribute('data-bs-theme', dataBsTheme)
    localStorage.setItem("data-bs-theme", dataBsTheme);
    updateThemeBtn();
}

// ==================== 布局切换（双栏/三栏） ====================
function toggleLayout() {
    var layout = document.documentElement.getAttribute('data-layout');
    var next = layout === '3' ? '2' : '3';
    document.documentElement.setAttribute('data-layout', next);
    localStorage.setItem('lcbk-layout', next);
    updateLayoutToggle();
}

function updateLayoutToggle() {
    var layout = document.documentElement.getAttribute('data-layout');
    var isThree = layout === '3';
    document.querySelectorAll('.layout-toggle').forEach(function (btn) {
        var icon3 = btn.querySelector('.ri-layout-3-line');
        var icon2 = btn.querySelector('.ri-layout-2-line');
        if (icon3) icon3.classList.toggle('d-none', isThree);
        if (icon2) icon2.classList.toggle('d-none', !isThree);
        btn.title = isThree ? btn.getAttribute('data-label-2') || '切换双栏/三栏' : btn.getAttribute('data-label-3') || '切换双栏/三栏';
    });
    var middle = document.getElementById('middle');
    if (middle) {
        middle.classList.toggle('col-lg-8', isThree);
        middle.classList.toggle('col-lg-11', !isThree);
    }
}

// ==================== 搜索框聚焦 ====================
function clickSearchIcon(idName) {
    document.querySelector('#' + idName).focus()
    return false
}

// ==================== 文章目录生成 ====================
function generateToc() {
    var toc = document.getElementById('toc');
    if (!toc) {
        return false;
    }
    var postContent = document.getElementById('post-content');
    if (!postContent) {
        return false;
    }
    var headings = postContent.querySelectorAll('h1, h2, h3, h4, h5, h6')
    if (!headings || headings.length === 0) {
        return false;
    }
    var tocContent = document.getElementById('toc-content');
    if (!tocContent) {
        return false;
    }

    var lastLevel = 0;
    var lastMaginLeft = 0;

    var tocList = document.createElement('ul');
    tocList.classList.add('list-group', 'list-group-flush')
    headings.forEach(function (item, index) {
        var titleId = 'title-' + index;
        item.id = titleId;

        var listItem = document.createElement('li');
        var link = document.createElement('a');
        listItem.classList.add('list-group-item');
        link.textContent = item.textContent;
        link.setAttribute('href', '#' + titleId);
        link.classList.add('link-body-emphasis')

        var level = parseInt(item.tagName.charAt(1));
        if (lastLevel === 0) {
            lastLevel = level;
        }
        var levelMargin = 20;
        if (level <= lastLevel) {
            var l = (lastLevel - level) * 20
            lastMaginLeft = lastMaginLeft - l
            if (lastMaginLeft < 0) {
                lastMaginLeft = 0
            }
        } else {
            lastMaginLeft = lastMaginLeft + (level - lastLevel) * 20
        }
        link.style.display = 'block'
        link.style.marginLeft = lastMaginLeft + 'px'
        listItem.append(link)
        tocContent.append(listItem)
        lastLevel = level;
    })
}

// ==================== 评论表单 - 记住用户信息 ====================
function commentRemember(name, elName) {
    let value = "";
    let nameEQ = name + "=";
    let cookies = document.cookie.split(';');
    for (let i = 0; i < cookies.length; i++) {
        let cookie = cookies[i];
        while (cookie.charAt(0) == ' ') {
            cookie = cookie.substring(1, cookie.length);
        }
        if (cookie.includes(nameEQ)) {
            value = cookie.substring(nameEQ.length, cookie.length);
        }
    }
    if (value == "" || !value.includes('=')) {
        return false;
    }
    document.getElementById(elName).value = decodeURIComponent(value.split('=')[1])
}

// ==================== 评论回复系统 ====================
(function () {
    var TIP_ID = 'comment-reply-tip',
        TIP_TEXT_ID = 'comment-reply-tip-text',
        CANCEL_ID = 'cancel-comment-reply-link',
        PARENT_ID = 'comment-parent',
        PLACEHOLDER_ATTR = 'data-original-placeholder';

    function getReplyAuthor(cid) {
        var comment = document.getElementById(cid);
        if (!comment) {
            return '';
        }
        var authorEl = comment.querySelector('.author-name');
        if (authorEl) {
            return authorEl.textContent.replace(/\s+/g, ' ').trim();
        }
        var authorAttr = comment.getAttribute('data-author');
        return authorAttr ? authorAttr.trim() : '';
    }

    window.EmlogComment = {
        dom: function (id) {
            return document.getElementById(id);
        },

        create: function (tag, attr) {
            var el = document.createElement(tag);

            for (var key in attr) {
                el.setAttribute(key, attr[key]);
            }

            return el;
        },

        reply: function (cid, coid) {
            var comment = this.dom(cid), parent = comment.parentNode,
                response = this.dom('comment-post'), input = this.dom(PARENT_ID),
                form = 'form' == response.tagName ? response : response.getElementsByTagName('form')[0],
                textarea = response.getElementsByTagName('textarea')[0];

            if (null == input) {
                input = this.create('input', {
                    'type': 'hidden',
                    'name': 'parent',
                    'id': PARENT_ID
                });

                form.appendChild(input);
            }

            input.setAttribute('value', coid);

            if (null == this.dom('comment-form-place-holder')) {
                var holder = this.create('div', {
                    'id': 'comment-form-place-holder'
                });

                response.parentNode.insertBefore(holder, response);
            }

            comment.appendChild(response);
            this.dom(CANCEL_ID).style.display = '';

            // 回复提示：placeholder 显示 @用户名 + 高亮提示条
            var author = getReplyAuthor(cid);
            if (null != textarea) {
                var original = textarea.getAttribute(PLACEHOLDER_ATTR);
                if (original === null) {
                    original = textarea.getAttribute('placeholder') || '';
                    textarea.setAttribute(PLACEHOLDER_ATTR, original);
                }
                textarea.setAttribute('placeholder', author ? '@' + author + ' ' : original);
            }

            var tip = this.dom(TIP_ID);
            if (tip) {
                var tipText = this.dom(TIP_TEXT_ID);
                if (tipText) {
                    tipText.textContent = author ? '正在回复 @' + author : '';
                }
                tip.style.display = 'flex';
            }

            if (null != textarea && 'comment' == textarea.name) {
                textarea.focus();
            }

            return false;
        },

        cancelReply: function () {
            var response = this.dom('comment-post'),
                holder = this.dom('comment-form-place-holder'), input = this.dom(PARENT_ID),
                textarea = response ? response.getElementsByTagName('textarea')[0] : null;

            if (null != input) {
                input.parentNode.removeChild(input);
            }

            // 还原 placeholder 并隐藏提示条
            if (null != textarea) {
                var original = textarea.getAttribute(PLACEHOLDER_ATTR);
                if (original !== null) {
                    textarea.setAttribute('placeholder', original);
                }
            }

            var tip = this.dom(TIP_ID);
            if (tip) {
                tip.style.display = 'none';
            }

            if (null == holder) {
                return true;
            }

            this.dom(CANCEL_ID).style.display = 'none';
            holder.parentNode.insertBefore(response, holder);
            return false;
        }
    };
})();

// ==================== 评论 @用户名 高亮 ====================
function highlightCommentMentions(root) {
    if (!root || !document.createTreeWalker) {
        return;
    }
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
        acceptNode: function (node) {
            return node.textContent.indexOf('@') !== -1 ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT;
        }
    });
    var textNodes = [];
    while (walker.nextNode()) {
        textNodes.push(walker.currentNode);
    }
    var re = /(^|[\s>])@([\u4e00-\u9fa5\w][\u4e00-\u9fa5\w.-]*)/g;
    for (var i = 0; i < textNodes.length; i++) {
        var node = textNodes[i], text = node.textContent;
        if (!text || text.indexOf('@') < 0) {
            continue;
        }
        re.lastIndex = 0;
        var frag = document.createDocumentFragment(), lastIndex = 0, m;
        while ((m = re.exec(text)) !== null) {
            var prefix = m[1], highlightStart = m.index + prefix.length;
            if (highlightStart > lastIndex) {
                frag.appendChild(document.createTextNode(text.slice(lastIndex, highlightStart)));
            }
            var span = document.createElement('span');
            span.className = 'comment-mention';
            span.textContent = m[0].slice(prefix.length);
            frag.appendChild(span);
            lastIndex = re.lastIndex;
        }
        if (lastIndex < text.length) {
            frag.appendChild(document.createTextNode(text.slice(lastIndex)));
        }
        node.parentNode.replaceChild(frag, node);
    }
}

// ==================== 验证码刷新 ====================
function refreshCaptcha() {
    var captchaImg = document.getElementById('captcha');
    if (!captchaImg) {
        return;
    }
    var blogUrl = document.getElementById('blog_url');
    var basePath = blogUrl ? blogUrl.value : '';
    var timestamp = new Date().getTime();
    captchaImg.src = basePath + "include/lib/checkcode.php?" + timestamp;
}

// ==================== DOM 加载完成后初始化 ====================
window.addEventListener('DOMContentLoaded', function () {
    updateLayoutToggle();
    updateThemeBtn();
    generateToc();
    hljs.highlightAll();
    var tables = document.querySelectorAll('#post-content table');
    tables.forEach(function (table) {
        table.classList.add('table');
        table.classList.add('table-bordered');
        table.classList.add('table-striped');
    });
    var tablegroups = document.querySelectorAll('#post-content tbody');
    tablegroups.forEach(function (tbody) {
        tbody.classList.add('table-group-divider');
    });
    commentRemember("remember_author", "author")
    commentRemember("remember_mail", "mail")
    commentRemember("remember_url", "url")

    // 评论内容 @用户名 自动高亮
    var commentList = document.getElementById('comment-list');
    if (commentList) {
        highlightCommentMentions(commentList);
    }

    // 验证码点击刷新事件绑定
    var captchaImg = document.getElementById('captcha');
    if (captchaImg) {
        captchaImg.addEventListener('click', function () {
            refreshCaptcha();
            // 自动聚焦到验证码输入框
            var imgcodeInput = document.querySelector('input[name="imgcode"]');
            if (imgcodeInput) {
                imgcodeInput.focus();
            }
        });
    }

    // 左侧二级导航：fixed 飞出击出菜单（悬停 + 点击，坐标由 JS 校正）
    function memoPositionFlyout(item) {
        var trig = item.querySelector('.nav-link');
        var sub = item.querySelector('.category-submenu');
        if (!trig || !sub) {
            return;
        }
        var r = trig.getBoundingClientRect();
        var left = r.right + 30;
        if (left + sub.offsetWidth > window.innerWidth) {
            left = r.left - sub.offsetWidth - 30;
        }
        sub.style.top = Math.max(0, r.top) + 'px';
        sub.style.left = Math.max(0, left) + 'px';
    }
    function memoCloseFlyouts() {
        document.querySelectorAll('#left-nav .category-menu.is-open').forEach(function (el) {
            el.classList.remove('is-open');
        });
    }
    document.querySelectorAll('#left-nav .category-menu').forEach(function (item) {
        var trig = item.querySelector('.nav-link');
        if (!trig) {
            return;
        }
        var hideTimer;
        item.addEventListener('mouseenter', function () {
            clearTimeout(hideTimer);
            item.classList.add('is-open');
            memoPositionFlyout(item);
        });
        item.addEventListener('mouseleave', function () {
            hideTimer = setTimeout(memoCloseFlyouts, 120);
        });
        trig.addEventListener('click', function (e) {
            var wasOpen = item.classList.contains('is-open');
            memoCloseFlyouts();
            if (!wasOpen) {
                item.classList.add('is-open');
                memoPositionFlyout(item);
            }
            e.stopPropagation();
        });
    });
    var leftEl = document.getElementById('left-nav');
    if (leftEl) {
        leftEl.addEventListener('scroll', memoCloseFlyouts);
    }
    window.addEventListener('resize', memoCloseFlyouts);
    document.addEventListener('click', function (e) {
        if (!e.target.closest('#left-nav .category-menu')) {
            memoCloseFlyouts();
        }
    });
})
