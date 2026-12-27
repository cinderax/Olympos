/* Keeps a judge's typing safe on a weak signal. Nothing is sent from here. */
(function () {
  var box = document.getElementById("ssm-judge");
  if (!box) {
    return;
  }
  var banner = document.getElementById("ssm-offline");
  function signal() {
    banner.hidden = navigator.onLine;
  }
  window.addEventListener("online", signal);
  window.addEventListener("offline", signal);
  signal();

  function fields(form) {
    return Array.prototype.filter.call(form.elements, function (el) {
      return /^row\[/.test(el.name) && "hidden" !== el.type;
    });
  }

  Array.prototype.forEach.call(
    box.querySelectorAll(".ssm-judge-form"),
    function (form) {
      var key = form.getAttribute("data-key");
      try {
        var kept = JSON.parse(window.localStorage.getItem(key) || "null");
        if (kept) {
          fields(form).forEach(function (el) {
            if (el.name in kept) {
              el.value = kept[el.name];
            }
          });
          form.closest("details").open = true;
        }
      } catch (e) {}
      function keep() {
        var data = {};
        fields(form).forEach(function (el) {
          data[el.name] = el.value;
        });
        try {
          window.localStorage.setItem(key, JSON.stringify(data));
        } catch (e) {}
      }
      form.addEventListener("input", keep);
      form.addEventListener("change", keep);
      form.addEventListener("submit", function (event) {
        if (!navigator.onLine) {
          event.preventDefault();
          signal();
          banner.scrollIntoView();
        }
      });
    },
  );
  // A saved form gets a new version number, so copies under the old key are simply never read again.
})();
