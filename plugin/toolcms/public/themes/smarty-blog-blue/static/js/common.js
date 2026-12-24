jQuery(function($) {

	$('.nav-list .sub-nav').before('<em class="dot"><i class="down iconfont icon-Rectangle"></i></em>');
	$(".menu-btn").click(function() {
		$(".hua-navbar").append('<div class="hua-overlay"></div>');
		$(".nav-list").append('<div class="canvas-close"><i class="iconfont icon-error-1"></i></div>');

		$(".hua-navbar .nav-list").addClass("show");
		$(".hua-overlay,.canvas-close").click(function() {
			$(".hua-overlay,.canvas-close").remove();
			$(".hua-navbar .nav-list").removeClass("show");
		});
		return false;
	});
	$('.dot').click(function() {
		if ($('.nav-list').hasClass('show')) {
			$(this).next(".sub-nav").slideToggle();
			$(this).parents(".nav-list li").siblings().find(".sub-nav").slideUp();
		}
	});

	// ===== 搜索框：点击图标切换 .open 类，由 CSS 控制显隐 =====
	$(document).off('click.cmsSearch').on('click.cmsSearch', '.nav-search .s-btn', function(e) {
		e.preventDefault();
		e.stopPropagation();
		$(this).closest('.nav-search').toggleClass('open');
	});
	// 点击弹层内部不关闭
	$(document).off('click.cmsSearchInner').on('click.cmsSearchInner', '.nav-search .s-form', function(e) {
		e.stopPropagation();
	});
	// 点击空白处关闭
	$(document).off('click.cmsSearchClose').on('click.cmsSearchClose', function(e) {
		if ($(e.target).closest('.nav-search').length) return;
		$('.nav-search').removeClass('open');
	});

	$(".tabs li").click(function() {
		$(this).parent(".tabs").children("li").eq($(this).index()).addClass("active").siblings().removeClass("active");
		$(this).parent().parent().next(".tabCon").children(".article-item").eq($(this).index()).addClass("active").siblings().removeClass("active");
	});


	$('.cd-popup-trigger').click(function() {
		$('.cd-popup').toggleClass('is-visible');
	})
	$('.cd-popup-close').click(function() {
		$('.cd-popup').toggleClass('is-visible');
	});


	//右侧客服
	$('.rollbar-item').hide();

	//当滚动条的垂直位置距顶部100像素一下时，跳转链接出现，否则消失
	$(window).scroll(function() {
		if ($(window).scrollTop() > 500) {
			$('.rollbar-item').fadeIn(100);
		} else {
			$(".rollbar-item").fadeOut(100);
		}
	});
	//点击跳转链接，滚动条跳到0的位置，页面移动速度是1000

	$("#go-to-top").click(function() {
		$("html, body").animate({
			scrollTop: 0
		}, 1000);
		return false;
	});

	//右侧导航 - 二维码（PC 用 hover，移动端用 click）
	var isTouch = ('ontouchstart' in window) || navigator.maxTouchPoints > 0;

	if (isTouch) {
		$(".actions .wx").on("click", function(e) {
			e.stopPropagation();
			$(this).children(".rtbar_shwx").fadeToggle(100);
		});
		$(".actions .tel").on("click", function(e) {
			e.stopPropagation();
			$(this).children(".hua_cont").fadeToggle(100);
		});
		$(document).on("click", function() {
			$(".rtbar_shwx, .hua_cont").fadeOut(100);
		});
	} else {
		$(".actions .wx").hover(function() {
			$(this).children(".rtbar_shwx").fadeIn(100);
		}, function() {
			$(this).children(".rtbar_shwx").fadeOut(100);
		});
		$(".actions .tel").hover(function() {
			$(this).children(".hua_cont").fadeIn(100);
		}, function() {
			$(this).children(".hua_cont").fadeOut(100);
		});
	}

	// ===== 幻灯片 Swiper 初始化 =====
	var swiper = new Swiper('.swiper-le .swiper-container', {
		pagination: '.swiper-pagination',
		nextButton: '.swiper-button-next',
		prevButton: '.swiper-button-prev',
		autoplay: 5500,
		centeredSlides: true,
		paginationClickable: true,
		autoplayDisableOnInteraction: false,
		spaceBetween: 0,
		loop: true,
	});

	// ===== 首页 TAB 分页（fintech） =====
	var _content = [];

	var fintech = {
		_default: 15,
		_loading: 5,

		init: function() {
			var lis = $(".fintech .hidden li");
			$(".fintech ul.list").html("");
			for (var n = 0; n < this._default; n++) {
				lis.eq(n).appendTo(".fintech ul.list");
			}
			$(".fintech ul.list img").each(function() {
				$(this).attr('src', $(this).attr('realSrc'));
			});
			for (var i = this._default; i < lis.length; i++) {
				_content.push(lis.eq(i));
			}
			$(".fintech .hidden").html("");
		},

		loadMore: function() {
			var mLis = $(".fintech ul.list li").length;
			for (var i = 0; i < this._loading; i++) {
				var target = _content.shift();
				if (!target) {
					$('.fintech .more').html("<p>休息一下吧...</p>");
					break;
				}
				$(".fintech ul.list").append(target);
				$(".fintech ul.list img").eq(mLis + i).each(function() {
					$(this).attr('src', $(this).attr('realSrc'));
				});
			}
		}
	};
	window.fintech = fintech;
	fintech.init();

});