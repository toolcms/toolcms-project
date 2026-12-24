/**
 * TOOLCMS 主题通用 JavaScript
 * 功能：移动端菜单、搜索框、返回顶部、滚动事件、Tab切换等
 */

jQuery(function($) {
    var lastScrollTop = 0;
    var goToTop = document.getElementById('go-to-top');

    // ========== 滚动事件：控制返回顶部按钮显示 ==========
    $(window).on('scroll', function() {
        var scrollTop = window.scrollY;
        if (lastScrollTop < scrollTop && scrollTop > 50) {
            goToTop.classList.add('slideUp');
        } else if (lastScrollTop > scrollTop) {
            goToTop.classList.remove('slideUp');
        }
        lastScrollTop = scrollTop;
    });

    // ========== 移动端菜单 ==========
    // 菜单切换
    $('.menu-btn').on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        var $navList = $('.hua-navbar .nav-list').first();
        $navList.toggleClass('show');
        
        if ($navList.hasClass('show')) {
            if ($('.hua-overlay').length === 0) {
                $('body').append('<div class="hua-overlay"></div>');
            }
            $('body').css('overflow', 'hidden');
        } else {
            $('.hua-overlay').remove();
            $('body').css('overflow', '');
        }
        return false;
    });

    // 点击关闭按钮关闭菜单
    $(document).on('click', '.canvas-close', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        var $navList = $('.hua-navbar .nav-list').first();
        $navList.removeClass('show');
        $('.hua-overlay').remove();
        $('body').css('overflow', '');
        return false;
    });

    // 点击遮罩关闭菜单
    $(document).on('click', '.hua-overlay', function() {
        var $navList = $('.hua-navbar .nav-list').first();
        $navList.removeClass('show');
        $(this).remove();
        $('body').css('overflow', '');
    });

    // 点击菜单项后自动关闭
    $(document).on('click', '.nav-list.show > li > a', function(e) {
        if ($(this).hasClass('canvas-close')) {
            return;
        }
        
        if ($(this).closest('li').find('.sub-nav').length > 0 && !$(this).closest('li').hasClass('on')) {
            return;
        }
        
        if ($(window).width() <= 900) {
            var $navList = $('.hua-navbar .nav-list').first();
            $navList.removeClass('show');
            $('.hua-overlay').remove();
            $('body').css('overflow', '');
        }
    });

    // 子菜单展开/收起（移动端）
    $(document).on('click', '.nav-list li a', function(e) {
        var $li = $(this).closest('li');
        if ($li.find('.sub-nav').length > 0 && $(window).width() <= 900) {
            e.preventDefault();
            e.stopPropagation();
            $li.toggleClass('on');
            $li.find('.sub-nav').slideToggle(300);
        }
    });

    // ========== 窗口变化时重置菜单状态 ==========
    $(window).on('resize', function() {
        if ($(window).width() > 900) {
            var $navList = $('.hua-navbar .nav-list').first();
            $navList.removeClass('show');
            $('.hua-overlay').remove();
            $('body').css('overflow', '');
            $('.sub-nav').css('display', '');
            $('.nav-list li').removeClass('on');
        }
    });

    // ========== 搜索框 ==========
    $('.search-btn').on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        var $this = $(this);
        var $icon = $this.find('i');
        var $form = $('.s-form');
        
        if ($icon.hasClass('icon-sousuo')) {
            $icon.removeClass('icon-sousuo off').addClass('icon-error-1');
            $form.slideDown(0);
        } else {
            $icon.removeClass('icon-error-1').addClass('icon-sousuo off');
            $form.slideUp(0);
        }
        return false;
    });

    // ========== 点击其他区域关闭搜索 ==========
    $(document).on('click', function(e) {
        if ($(e.target).closest('.search-btn').length > 0) {
            return;
        }
        if ($(e.target).closest('.s-form').length > 0) {
            return;
        }
        
        var $icon = $('.search-btn').find('i');
        if ($icon.hasClass('icon-error-1')) {
            $icon.removeClass('icon-error-1').addClass('icon-sousuo off');
            $('.s-form').slideUp(0);
        }
    });

    // ========== 滚动更新 ==========
    $('.vgengxin li').hide();
    $('.vgengxin li').each(function(index) {
        $(this).delay(index * 300).fadeIn(300);
    });

    // ========== 返回顶部 ==========
    $('#go-to-top').on('click', function() {
        $('html, body').animate({ scrollTop: 0 }, 800);
        return false;
    });

    // ========== 返回顶部 ==========
    var offset = 300,
        offset_opacity = 1200,
        scroll_top_duration = 700,
        $back_to_top = $('.icon-top');
        
    $(window).scroll(function() {
        // 控制返回顶部按钮显示
        if ($(window).scrollTop() > 500) {
            $('.rollbar-item').fadeIn(100);
        } else {
            $('.rollbar-item').fadeOut(100);
        }
        
        // comm.js 的滚动控制
        if ($(this).scrollTop() > offset) {
            $back_to_top.addClass('cd-is-visible');
        } else {
            $back_to_top.removeClass('cd-is-visible cd-fade-out');
        }
        if ($(this).scrollTop() > offset_opacity) {
            $back_to_top.addClass('cd-fade-out');
        }
    });

    // ========== 微信二维码悬停 ==========
    $('.contbar.wx').hover(
        function() {
            $(this).find('.rtbar_shwx').fadeIn(100);
        },
        function() {
            $(this).find('.rtbar_shwx').fadeOut(100);
        }
    );

    // ========== Tab切换 ==========
    $('#tab li').click(function() {
        $(this).addClass('tab-current').siblings().removeClass('tab-current');
        $('#tab-content>section:eq(' + $(this).index() + ')').show().siblings().hide();
    });

    $('#tab1 li').click(function() {
        $(this).addClass('tab-current1').siblings().removeClass('tab-current1');
        $('#tab-content1>section:eq(' + $(this).index() + ')').show().siblings().hide();
    });

    $('#tab2 li').click(function() {
        $(this).addClass('tab-current2').siblings().removeClass('tab-current2');
        $('#tab-content2>section:eq(' + $(this).index() + ')').show().siblings().hide();
    });
});