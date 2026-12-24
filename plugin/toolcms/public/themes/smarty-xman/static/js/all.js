$(function () {

    // 滚动条滚动到一定距离时，左侧悬浮栏置顶
    $(window).scroll(function () {
        var s = $(window).scrollTop();
        if (s > 10) {
            $(".share-box").addClass("share-box-fixed");
        } else {
            $(".share-box").removeClass("share-box-fixed");
        }
    });

    // 滚动条滚动时，指定元素置顶
    $(window).scroll(function () {
        var s = $(window).scrollTop();
        if (s > 10) {
            $("#gundong").addClass("share-box-fixed");
        } else {
            $("#gundong").removeClass("share-box-fixed");
        }
    });

});

// 列表 ajax 加载更多
jQuery(document).ready(function ($) {
    $('div.nav-links a').click(function () {
        $this = $(this);
        $this.addClass('loading');
        var href = $this.attr("href");
        if (href != undefined) {
            $.ajax({
                url: href,
                type: "get",
                error: function (request) {
                },
                success: function (data) {
                    $this.removeClass('loading');
                    var $res = $(data).find(".listloop");
                    $('.ul-list').append($res);
                    var newhref = $(data).find(".nav-links a").attr("href");
                    if (newhref != undefined) {
                        $(".nav-links a").attr("href", newhref);
                    } else {
                        $(".nav-links").hide();
                    }
                }
            });
        }
        return false;
    });
});

// 返回顶部
$(window).scroll(function () {
    if ($(this).scrollTop() != 0) {
        $(".scroll-top").fadeIn();
    } else {
        $(".scroll-top").fadeOut();
    }
});

$(".scroll-top").click(function () {
    $("body,html").animate(
        {
            scrollTop: 0
        },
        800
    );
});
    
// 移动端导航展开/收起
$(document).on('click', '.wapnav-toggle', function () {
    $('.share-box').toggleClass('nav-open');
    return false;
});

// 点击菜单里任意链接后自动收起
$(document).on('click', '.share-box.nav-open ul a', function () {
    $('.share-box').removeClass('nav-open');
});

// 点击菜单外部自动收起
$(document).on('click', function (e) {
    if (!$(e.target).closest('.share-box').length) {
        $('.share-box').removeClass('nav-open');
    }
});
	
/*!
 * Theia Sticky Sidebar v1.7.0
 * https://github.com/WeCodePixels/theia-sticky-sidebar
 */!function(f){f.fn.theiaStickySidebar=function(g){function a(g,a){var gO=A(g,a);gO||(console.log("TSS: Body width smaller than options.minWidth. Init is delayed."),f(document).on("scroll."+g.namespace,function(g,a){return function(gO){var d=A(g,a);d&&f(this).unbind(gO)}}(g,a)),f(window).on("resize."+g.namespace,function(g,a){return function(gO){var d=A(g,a);d&&f(this).unbind(gO)}}(g,a)))}function A(g,a){return g.initialized===!0||!(f("body").width()<g.minWidth)&&(gO(g,a),!0)}function gO(g,a){g.initialized=!0;var A=f("#theia-sticky-sidebar-stylesheet-"+g.namespace);0===A.length&&f("head").append(f('<style id="theia-sticky-sidebar-stylesheet-'+g.namespace+'">.theiaStickySidebar:after {content: ""; display: table; clear: both;}</style>')),a.each(function(){function a(){gO.fixedScrollTop=0,gO.sidebar.css({"min-height":"1px"}),gO.stickySidebar.css({position:"static",width:"",transform:"none"})}function A(g){var a=g.height();return g.children().each(function(){a=Math.max(a,f(this).height())}),a}var gO={};if(gO.sidebar=f(this),gO.options=g||{},gO.container=f(gO.options.containerSelector),0==gO.container.length&&(gO.container=gO.sidebar.parent()),gO.sidebar.parents().css("-webkit-transform","none"),gO.sidebar.css({position:gO.options.defaultPosition,overflow:"visible","-webkit-box-sizing":"border-box","-moz-box-sizing":"border-box","box-sizing":"border-box"}),gO.stickySidebar=gO.sidebar.find(".theiaStickySidebar"),0==gO.stickySidebar.length){var W=/(?:text|application)\/(?:x-)?(?:javascript|ecmascript)/i;gO.sidebar.find("script").filter(function(f,g){return 0===g.type.length||g.type.match(W)}).remove(),gO.stickySidebar=f("<div>").addClass("theiaStickySidebar").append(gO.sidebar.children()),gO.sidebar.append(gO.stickySidebar)}gO.marginBottom=parseInt(gO.sidebar.css("margin-bottom")),gO.paddingTop=parseInt(gO.sidebar.css("padding-top")),gO.paddingBottom=parseInt(gO.sidebar.css("padding-bottom"));var e=gO.stickySidebar.offset().top,J=gO.stickySidebar.outerHeight();gO.stickySidebar.css("padding-top",1),gO.stickySidebar.css("padding-bottom",1),e-=gO.stickySidebar.offset().top,J=gO.stickySidebar.outerHeight()-J-e,0==e?(gO.stickySidebar.css("padding-top",0),gO.stickySidebarPaddingTop=0):gO.stickySidebarPaddingTop=1,0==J?(gO.stickySidebar.css("padding-bottom",0),gO.stickySidebarPaddingBottom=0):gO.stickySidebarPaddingBottom=1,gO.previousScrollTop=null,gO.fixedScrollTop=0,a(),gO.onScroll=function(gO){if(gO.stickySidebar.is(":visible")){if(f("body").width()<gO.options.minWidth)return void a();if(gO.options.disableOnResponsiveLayouts){var W=gO.sidebar.outerWidth("none"==gO.sidebar.css("float"));if(W+50>gO.container.width())return void a()}var e=f(document).scrollTop(),J="static";if(e>=gO.sidebar.offset().top+(gO.paddingTop-gO.options.additionalMarginTop)){var gg,fU=gO.paddingTop+g.additionalMarginTop,gZ=gO.paddingBottom+gO.marginBottom+g.additionalMarginBottom,fd=gO.sidebar.offset().top,dU=gO.sidebar.offset().top+A(gO.container),c=0+g.additionalMarginTop,N=gO.stickySidebar.outerHeight()+fU+gZ<f(window).height();gg=N?c+gO.stickySidebar.outerHeight():f(window).height()-gO.marginBottom-gO.paddingBottom-g.additionalMarginBottom;var gM=fd-e+gO.paddingTop,dC=dU-e-gO.paddingBottom-gO.marginBottom,fC=gO.stickySidebar.offset().top-e,eG=gO.previousScrollTop-e;"fixed"==gO.stickySidebar.css("position")&&"modern"==gO.options.sidebarBehavior&&(fC+=eG),"stick-to-top"==gO.options.sidebarBehavior&&(fC=g.additionalMarginTop),"stick-to-bottom"==gO.options.sidebarBehavior&&(fC=gg-gO.stickySidebar.outerHeight()),fC=eG>0?Math.min(fC,c):Math.max(fC,gg-gO.stickySidebar.outerHeight()),fC=Math.max(fC,gM),fC=Math.min(fC,dC-gO.stickySidebar.outerHeight());var dUh=gO.container.height()==gO.stickySidebar.outerHeight();J=(dUh||fC!=c)&&(dUh||fC!=gg-gO.stickySidebar.outerHeight())?e+fC-gO.sidebar.offset().top-gO.paddingTop<=g.additionalMarginTop?"static":"absolute":"fixed"}if("fixed"==J){var ad=f(document).scrollLeft();gO.stickySidebar.css({position:"fixed",width:d(gO.stickySidebar)+"px",transform:"translateY("+fC+"px)",left:gO.sidebar.offset().left+parseInt(gO.sidebar.css("padding-left"))-ad+"px",top:"0px"})}else if("absolute"==J){var F={};"absolute"!=gO.stickySidebar.css("position")&&(F.position="absolute",F.transform="translateY("+(e+fC-gO.sidebar.offset().top-gO.stickySidebarPaddingTop-gO.stickySidebarPaddingBottom)+"px)",F.top="0px"),F.width=d(gO.stickySidebar)+"px",F.left="",gO.stickySidebar.css(F)}else"static"==J&&a();"static"!=J&&1==gO.options.updateSidebarHeight&&gO.sidebar.css({"min-height":gO.stickySidebar.outerHeight()+gO.stickySidebar.offset().top-gO.sidebar.offset().top+gO.paddingBottom}),gO.previousScrollTop=e}},gO.onScroll(gO),f(document).on("scroll."+gO.options.namespace,function(f){return function(){f.onScroll(f)}}(gO)),f(window).on("resize."+gO.options.namespace,function(f){return function(){f.stickySidebar.css({position:"static"}),f.onScroll(f)}}(gO)),"undefined"!=typeof ResizeSensor&&new ResizeSensor(gO.stickySidebar[0],function(f){return function(){f.onScroll(f)}}(gO))})}function d(f){var g;try{g=f[0].getBoundingClientRect().width}catch(f){}return"undefined"==typeof g&&(g=f.width()),g}var W={containerSelector:"",additionalMarginTop:0,additionalMarginBottom:0,updateSidebarHeight:!0,minWidth:0,disableOnResponsiveLayouts:!0,sidebarBehavior:"modern",defaultPosition:"relative",namespace:"TSS"};return g=f.extend(W,g),g.additionalMarginTop=parseInt(g.additionalMarginTop)||0,g.additionalMarginBottom=parseInt(g.additionalMarginBottom)||0,a(g,this),this}}(jQuery);$(document).ready(function(){$("#sidebar").theiaStickySidebar({additionalMarginTop:20})});