(() => {
  const toggle = document.querySelector(".ol-nav-toggle");
  const nav = document.querySelector("#ol-primary-nav");

  if (!toggle || !nav) {
    return;
  }

  const closeMenu = () => {
    nav.classList.remove("is-open");
    toggle.setAttribute("aria-expanded", "false");
  };

  toggle.addEventListener("click", () => {
    const expanded = toggle.getAttribute("aria-expanded") === "true";
    nav.classList.toggle("is-open", !expanded);
    toggle.setAttribute("aria-expanded", String(!expanded));
  });

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && nav.classList.contains("is-open")) {
      closeMenu();
      toggle.focus();
    }
  });

  window.addEventListener("resize", () => {
    if (window.innerWidth >= 860) {
      closeMenu();
    }
  });
})();

// Warrior profiles open in a dialog. Without it, the links go to the warriors page.
(() => {
  const dialog = document.querySelector(".ol-dialog");

  if (!dialog || typeof dialog.showModal !== "function") {
    return;
  }

  const body = dialog.querySelector(".ol-dialog-body");

  document.addEventListener("click", (event) => {
    const link = event.target.closest("[data-warrior]");
    if (
      !link ||
      event.button !== 0 ||
      event.ctrlKey ||
      event.metaKey ||
      event.shiftKey
    ) {
      return;
    }
    const profile = document.getElementById(
      `ol-profile-${link.dataset.warrior}`,
    );
    if (!profile) {
      return;
    }
    event.preventDefault();
    body.replaceChildren(profile.content.cloneNode(true));
    dialog.showModal();
    dialog.scrollTop = 0;
  });

  dialog.addEventListener("click", (event) => {
    if (event.target === dialog || event.target.closest(".ol-dialog-close")) {
      dialog.close();
    }
  });
})();
