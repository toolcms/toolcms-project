
var s = document.location;
$(".navbar a").each(function() {
  if (this.href == s.toString().split("#")[0]) {
    $(this).addClass("active");
    return false;
  }
});
const menuToggle = document.getElementById("menuToggle");
const mainNav = document.getElementById("mainNav");
const submenuToggles = document.querySelectorAll(".submenu-toggle");
const searchToggle = document.getElementById("searchToggle");
const mobileSearchToggle = document.getElementById("mobileSearchToggle");
const searchPanel = document.getElementById("searchPanel");
const mobileOverlay = document.getElementById("mobileOverlay");
const backToTop = document.getElementById("backToTop");

function isMobileViewport() {
  return window.innerWidth < 1024;
}

function isSearchPanelOpen() {
  return searchPanel.classList.contains("open");
}

function updateMobileOverlay() {
  const menuOpen = isMobileViewport() && mainNav.classList.contains("translate-x-0");
  const shouldShow = isMobileViewport() && (menuOpen || isSearchPanelOpen());
  mobileOverlay.classList.toggle("hidden", !shouldShow);
}

function openMobileMenu() {
  mainNav.classList.add("translate-x-0");
  mainNav.classList.remove("-translate-x-full");
}

function closeMobileMenu() {
  if (isMobileViewport()) {
    mainNav.classList.remove("translate-x-0");
    mainNav.classList.add("-translate-x-full");
    closeAllSubmenus();
  }
}

menuToggle.addEventListener("click", () => {
  if (isMobileViewport() && isSearchPanelOpen()) {
    closeSearchPanel();
  }

  if (!mainNav.classList.contains("translate-x-0")) {
    openMobileMenu();
  } else {
    closeMobileMenu();
  }
  updateMobileOverlay();
});

function closeAllSubmenus(exceptId) {
  document.querySelectorAll(".submenu").forEach((menu) => {
    if (menu.id !== exceptId) {
      menu.classList.remove("open");
      const matchedToggle = document.querySelector(`.submenu-toggle[data-submenu="${menu.id}"]`);
      if (matchedToggle) {
        matchedToggle.setAttribute("aria-expanded", "false");
      }
    }
  });
}

submenuToggles.forEach((toggle) => {
  toggle.addEventListener("click", (event) => {
    event.preventDefault();
    event.stopPropagation();

    if (window.innerWidth >= 1024) {
      return;
    }

    if (toggle.dataset.animating === "true") {
      return;
    }

    const targetId = toggle.dataset.submenu;
    const submenu = document.getElementById(targetId);
    const shouldOpen = !submenu.classList.contains("open");

    toggle.dataset.animating = "true";
    closeAllSubmenus(targetId);
    submenu.classList.toggle("open", shouldOpen);
    toggle.setAttribute("aria-expanded", shouldOpen ? "true" : "false");

    window.setTimeout(() => {
      toggle.dataset.animating = "false";
    }, 260);
  });
});

function openSearchPanel() {
  if (isSearchPanelOpen()) {
    return;
  }
  if (isMobileViewport()) {
    closeMobileMenu();
  }
  searchPanel.classList.add("open");
  updateMobileOverlay();
}

function closeSearchPanel() {
  if (!isSearchPanelOpen()) {
    return;
  }
  searchPanel.classList.remove("open");
  updateMobileOverlay();
}

function toggleSearchPanel() {
  if (isSearchPanelOpen()) {
    closeSearchPanel();
  } else {
    openSearchPanel();
  }
}

function updateBackToTop() {
  backToTop.classList.toggle("hidden", window.scrollY < 280);
}

searchToggle.addEventListener("click", (event) => {
  event.stopPropagation();
  toggleSearchPanel();
});
mobileSearchToggle.addEventListener("click", (event) => {
  event.stopPropagation();
  toggleSearchPanel();
});

mobileOverlay.addEventListener("click", () => {
  closeMobileMenu();
  closeSearchPanel();
  updateMobileOverlay();
});

backToTop.addEventListener("click", () => {
  window.scrollTo({ top: 0, behavior: "smooth" });
});

window.addEventListener("scroll", updateBackToTop, { passive: true });

document.addEventListener("click", (event) => {
  const clickedInsideSearch = searchPanel.contains(event.target) || searchToggle.contains(event.target) || mobileSearchToggle.contains(event.target);
  const clickedInsideNav = mainNav.contains(event.target) || menuToggle.contains(event.target);

  if (!clickedInsideSearch) {
    closeSearchPanel();
  }

  if (window.innerWidth < 1024 && !clickedInsideNav) {
    closeMobileMenu();
    updateMobileOverlay();
  }
});

window.addEventListener("resize", () => {
  if (window.innerWidth >= 1024) {
    mainNav.classList.add("translate-x-0");
    mainNav.classList.remove("-translate-x-full");
    closeAllSubmenus();
    mobileOverlay.classList.add("hidden");
  } else {
    mainNav.classList.remove("translate-x-0");
    mainNav.classList.add("-translate-x-full");
    updateMobileOverlay();
  }
});

if (window.innerWidth >= 1024) {
  mainNav.classList.add("translate-x-0");
  mainNav.classList.remove("-translate-x-full");
} else {
  mainNav.classList.remove("translate-x-0");
  mainNav.classList.add("-translate-x-full");
}

updateBackToTop();