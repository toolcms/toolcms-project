/* ── 移动端抽屉 ── */
function openDrawer() {
    $('#mobile-drawer').css('display', 'block');
    setTimeout(function() { $('#mobile-drawer').addClass('open'); }, 10);
    $('#mobile-overlay').addClass('open');
    $('#mobile-menu-btn').addClass('open').attr({
        'aria-expanded': 'true',
        'aria-label': '关闭导航菜单'
    });
    $('#mobile-drawer').attr('aria-hidden', 'false');
    $('body').addClass('mobile-nav-open');
}

function closeDrawer() {
    $('#mobile-drawer').removeClass('open');
    $('#mobile-overlay').removeClass('open');
    $('#mobile-menu-btn').removeClass('open').attr({
        'aria-expanded': 'false',
        'aria-label': '打开导航菜单'
    });
    $('#mobile-drawer').attr('aria-hidden', 'true');
    $('body').removeClass('mobile-nav-open');
    setTimeout(function() {
        if (!$('#mobile-drawer').hasClass('open')) $('#mobile-drawer').css('display', 'none');
    }, 320);
}
$('#mobile-menu-btn').on('click', function() {
    $('#mobile-drawer').hasClass('open') ? closeDrawer() : openDrawer();
});
$('#mobile-overlay').on('click', closeDrawer);
$(document).on('keydown.mobileDrawer', function(event) {
    if (event.key === 'Escape' && $('#mobile-drawer').hasClass('open')) closeDrawer();
});
$(window).on('resize.mobileDrawer', function() {
    if (window.innerWidth > 1024 && $('#mobile-drawer').hasClass('open')) closeDrawer();
});

/* ── 活动弹窗（右侧喇叭按钮唤起） ── */
(function() {
    var modal = document.getElementById('pb-campaign-modal');
    if (!modal) return;

    var lastTrigger = null;

    function getFocusableElements() {
        return Array.prototype.slice.call(modal.querySelectorAll('a[href], button:not([disabled])'))
            .filter(function(element) { return element.offsetParent !== null; });
    }

    function setTriggerState(expanded) {
        Array.prototype.forEach.call(document.querySelectorAll('[data-campaign-trigger]'), function(trigger) {
            trigger.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        });
    }

    function openCampaign(trigger) {
        lastTrigger = trigger || document.activeElement;
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('pb-campaign-open');
        setTriggerState(true);
        window.setTimeout(function() {
            var closeButton = modal.querySelector('.pb-campaign-close');
            if (closeButton) closeButton.focus();
        }, 40);
    }

    function closeCampaign() {
        if (!modal.classList.contains('is-open')) return;
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('pb-campaign-open');
        setTriggerState(false);
        if (lastTrigger && typeof lastTrigger.focus === 'function' && document.contains(lastTrigger)) {
            lastTrigger.focus();
        }
    }

    document.addEventListener('click', function(event) {
        var trigger = event.target.closest ? event.target.closest('[data-campaign-trigger]') : null;
        if (trigger) {
            event.preventDefault();
            openCampaign(trigger);
            return;
        }
        if (event.target.closest && event.target.closest('[data-campaign-close]')) closeCampaign();
    });

    document.addEventListener('keydown', function(event) {
        if (!modal.classList.contains('is-open')) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeCampaign();
            return;
        }
        if (event.key !== 'Tab') return;

        var focusable = getFocusableElements();
        if (!focusable.length) return;
        var first = focusable[0];
        var last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });

    window.PBCampaign = {
        open: openCampaign,
        close: closeCampaign
    };
}());

/* ── 公告跑马灯 ── */
(function marquee() {
    var $el = $('#notice-text');
    var pW = $el.parent().width();
    var tW = $el.width();
    if (tW <= pW) return;
    var pos = 0;
    setInterval(function() {
        pos -= 1;
        if (Math.abs(pos) > tW) pos = pW;
        $el.css('transform', 'translateX(' + pos + 'px)');
    }, 22);
})();

/* ── 移动端子菜单折叠 ── */
$('.m-nav-item.has-sub .m-nav-top').on('click', function() {
    var $item = $(this).closest('.m-nav-item');
    var isOpen = $item.hasClass('open');
    $('.m-nav-item.open').not($item).removeClass('open').find('.m-sub').slideUp(220);
    if (isOpen) {
        $item.removeClass('open');
        $item.find('.m-sub').slideUp(220);
    } else {
        $item.addClass('open');
        $item.find('.m-sub').slideDown(220);
    }
});

/* ── Tabs ── */
$('.tab').on('click', function() {
    $(this).siblings('.tab').removeClass('active');
    $(this).addClass('active');
});

/* ── 回顶部（滚动超过页面 1/3 显示） ── */
$(window).on('scroll', function() {
    if ($(this).scrollTop() > $(document).height() / 3) {
        $('#back-top').removeClass('is-hidden');
    } else {
        $('#back-top').addClass('is-hidden');
    }
});
$('#back-top').on('click', function() {
    $('html,body').animate({ scrollTop: 0 }, 400);
    $(this).addClass('is-hidden');
});

/* ── 站内搜索下拉面板 ── */
$(document).ready(function() {
    var $searchTrigger  = $('.pb-search-trigger');
    var $searchDropdown = $('#pbSearchDropdown');
    var $searchInput    = $('#pbSearchInput');

    $searchTrigger.on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        if ($searchDropdown.hasClass('active')) {
            closeSearchDropdown();
        } else {
            $searchDropdown.addClass('active');
            $searchTrigger.attr('aria-expanded', 'true');
            setTimeout(function() {
                $searchInput.focus();
            }, 120);
        }
    });

    $searchDropdown.on('click', function(e) {
        e.stopPropagation();
    });

    $(document).on('click', function() {
        closeSearchDropdown();
    });

    $(document).on('keydown', function(e) {
        if (e.key === 'Escape' && $searchDropdown.hasClass('active')) {
            closeSearchDropdown();
        }
    });

    function closeSearchDropdown() {
        $searchDropdown.removeClass('active');
        $searchTrigger.attr('aria-expanded', 'false');
        $searchInput.blur();
    }
});

/* ── 滚动进场动画 ── */
function checkVis() {
    $('.section').each(function() {
        var top = $(this).offset().top;
        var bot = $(window).scrollTop() + $(window).height();
        if (bot > top + 50 && !$(this).hasClass('vis')) {
            $(this).addClass('vis').css({ opacity: 0, transform: 'translateY(20px)' })
                .animate({ opacity: 1 }, {
                    duration: 400,
                    step: function(n) { $(this).css('transform', 'translateY(' + (1 - n) * 20 + 'px)'); }
                });
        }
    });
}
$(window).on('scroll', checkVis);
checkVis();

/* ── 滚动时 Header 加深阴影 ── */
$(window).on('scroll', function() {
    $('.site-header').css('box-shadow',
        $(this).scrollTop() > 10 ?
        '0 2px 18px rgba(15,17,23,.13)' :
        '0 1px 8px rgba(15,17,23,.06)'
    );
});

/* ── Mobile footer accordion ── */
$(function() {
    var $footerColumns = $('.footer-col');
    var $footerToggles = $('.footer-nav-toggle');

    $footerToggles.on('click', function() {
        if (window.innerWidth > 768) return;
        var $toggle = $(this);
        var $column = $toggle.closest('.footer-col');
        var shouldOpen = !$column.hasClass('open');
        $footerColumns.not($column).removeClass('open')
            .find('.footer-nav-toggle').attr('aria-expanded', 'false');
        $column.toggleClass('open', shouldOpen);
        $toggle.attr('aria-expanded', shouldOpen ? 'true' : 'false');
    });

    function syncFooterNavigation() {
        if (window.innerWidth > 768) {
            $footerColumns.removeClass('open');
            $footerToggles.attr('aria-expanded', 'true');
        } else {
            $footerToggles.each(function() {
                $(this).attr('aria-expanded', $(this).closest('.footer-col').hasClass('open') ? 'true' : 'false');
            });
        }
    }

    syncFooterNavigation();
    $(window).on('resize.footerNavigation', syncFooterNavigation);
});