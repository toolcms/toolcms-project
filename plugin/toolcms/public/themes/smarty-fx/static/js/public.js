$(document).ready(function() {
    function syncDropdownToggle() {
        $('.dropdown-toggle').each(function() {
            var $this = $(this);
            // 只处理真正有下拉菜单的，没有 .dropdown-menu 的跳过
            if ($this.siblings('.dropdown-menu').length === 0 && $this.next('.dropdown-menu').length === 0) {
                $this.removeAttr('data-bs-toggle');
                return;
            }
            if (window.innerWidth >= 992) {
                $this.removeAttr('data-bs-toggle');
            } else {
                $this.attr('data-bs-toggle', 'dropdown');
            }
        });
    }
    syncDropdownToggle();
    $(window).resize(syncDropdownToggle);
});