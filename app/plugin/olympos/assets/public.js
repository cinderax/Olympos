(function () {
  "use strict";

  function updateCountdowns() {
    var nodes = document.querySelectorAll(
      ".ssm-public .ssm-countdown[data-target]",
    );
    var now = Date.now();
    nodes.forEach(function (el) {
      var targetMs = Date.parse(el.getAttribute("data-target") || "");
      var endsAttr = el.getAttribute("data-ends") || "";
      var endsMs = endsAttr ? Date.parse(endsAttr) : NaN;
      if (Number.isNaN(targetMs)) {
        return;
      }
      if (!Number.isNaN(endsMs) && now >= endsMs) {
        el.outerHTML =
          '<p class="ssm-countdown-state">This Sports Meet edition has concluded.</p>';
        return;
      }
      if (now >= targetMs) {
        el.outerHTML =
          '<p class="ssm-countdown-state ssm-live-pill">Sports Meet is underway!</p>';
        return;
      }
      var diff = Math.max(0, Math.floor((targetMs - now) / 1000));
      var days = Math.floor(diff / 86400);
      var hours = Math.floor((diff % 86400) / 3600);
      var mins = Math.floor((diff % 3600) / 60);
      var secs = diff % 60;
      var set = function (key, val) {
        var target = el.querySelector('[data-cd="' + key + '"]');
        if (target) {
          target.textContent = val;
        }
      };
      set("days", String(days));
      set("hours", String(hours).padStart(2, "0"));
      set("mins", String(mins).padStart(2, "0"));
      set("secs", String(secs).padStart(2, "0"));
    });
  }

  function applyFilters(root) {
    var form = root.querySelector("[data-ssm-filter-form]");
    if (!form) {
      return;
    }
    // [ssm_home] holds several sections; filter only the one that owns this form.
    root = form.closest("section") || root;
    var kind = form.getAttribute("data-ssm-filter-form");
    var rows = root.querySelectorAll("[data-ssm-row]");
    var emptyMsg = root.querySelector(".ssm-no-matches");
    var tableWrap = root.querySelector(".ssm-table-wrap");
    var visible = 0;

    var readVal = function (name) {
      var input = form.querySelector('[name="' + name + '"]');
      return input ? String(input.value || "").trim() : "";
    };

    if ("timetable" === kind) {
      var q = readVal("ssm_q").toLowerCase();
      var day = readVal("ssm_day");
      var type = readVal("ssm_type");
      var age = readVal("ssm_age");
      var div = readVal("ssm_div");
      var status = readVal("ssm_status");

      rows.forEach(function (row) {
        var ok = true;
        if (q && (row.getAttribute("data-search") || "").indexOf(q) === -1) {
          ok = false;
        }
        if (day && row.getAttribute("data-day") !== day) {
          ok = false;
        }
        if (type && row.getAttribute("data-type") !== type) {
          ok = false;
        }
        if (age && row.getAttribute("data-age") !== age) {
          ok = false;
        }
        if (div && row.getAttribute("data-div") !== div) {
          ok = false;
        }
        if (status && row.getAttribute("data-status") !== status) {
          ok = false;
        }
        row.hidden = !ok;
        if (ok) {
          visible++;
        }
      });
      if (tableWrap) {
        tableWrap.hidden = visible === 0;
      }
    } else if ("results" === kind) {
      var rq = readVal("ssm_rq").toLowerCase();
      var rtype = readVal("ssm_rtype");
      var rage = readVal("ssm_rage");

      rows.forEach(function (row) {
        var ok = true;
        if (rq && (row.getAttribute("data-search") || "").indexOf(rq) === -1) {
          ok = false;
        }
        if (rtype && row.getAttribute("data-type") !== rtype) {
          ok = false;
        }
        if (rage && row.getAttribute("data-age") !== rage) {
          ok = false;
        }
        row.hidden = !ok;
        if (ok) {
          visible++;
        }
      });
    }

    if (emptyMsg) {
      emptyMsg.hidden = visible > 0;
    }
  }

  function snapshotFilters(root) {
    var form = root.querySelector("[data-ssm-filter-form]");
    if (!form) {
      return null;
    }
    var state = {};
    form.querySelectorAll("input[name], select[name]").forEach(function (el) {
      state[el.name] = el.value;
    });
    return state;
  }

  function restoreFilters(root, state) {
    if (!state) {
      return;
    }
    var form = root.querySelector("[data-ssm-filter-form]");
    if (!form) {
      return;
    }
    Object.keys(state).forEach(function (name) {
      var el = form.querySelector('[name="' + name + '"]');
      if (el) {
        el.value = state[name];
      }
    });
    applyFilters(root);
  }

  function refreshWidget(root, announce) {
    var cfg = window.SSM_PUBLIC || {};
    if (!cfg.ajaxUrl) {
      return;
    }
    var editionId = root.getAttribute("data-ssm-edition");
    var widget = root.getAttribute("data-ssm-widget");
    var atts = root.getAttribute("data-ssm-atts") || "{}";
    var filters = snapshotFilters(root);
    var url =
      cfg.ajaxUrl +
      "?action=ssm_render" +
      "&edition_id=" +
      encodeURIComponent(editionId) +
      "&widget=" +
      encodeURIComponent(widget) +
      "&atts=" +
      encodeURIComponent(atts);

    fetch(url, { credentials: "same-origin" })
      .then(function (r) {
        return r.json();
      })
      .then(function (payload) {
        if (
          !payload ||
          !payload.success ||
          !payload.data ||
          !payload.data.html
        ) {
          return;
        }
        root.innerHTML = payload.data.html;
        root.setAttribute("data-ssm-dv", String(payload.data.data_version));
        restoreFilters(root, filters);
        if (announce) {
          var live = root.querySelector(".ssm-live-status");
          if (live) {
            live.textContent = "Updated.";
          }
        }
      })
      .catch(function () {});
  }

  function pollLive() {
    var cfg = window.SSM_PUBLIC || {};
    if (!cfg.ajaxUrl || document.visibilityState !== "visible") {
      return;
    }
    var liveWidgets = document.querySelectorAll(
      '.ssm-public[data-ssm-live="1"]',
    );
    if (!liveWidgets.length) {
      return;
    }
    var byEdition = {};
    liveWidgets.forEach(function (el) {
      var ed = el.getAttribute("data-ssm-edition");
      if (ed) {
        byEdition[ed] = byEdition[ed] || [];
        byEdition[ed].push(el);
      }
    });

    Object.keys(byEdition).forEach(function (editionId) {
      var widgets = byEdition[editionId];
      var url =
        cfg.ajaxUrl +
        "?action=ssm_poll&edition_id=" +
        encodeURIComponent(editionId);
      fetch(url, { credentials: "same-origin" })
        .then(function (r) {
          return r.json();
        })
        .then(function (payload) {
          if (!payload || !payload.success || !payload.data) {
            return;
          }
          var nextDv = String(payload.data.data_version);
          widgets.forEach(function (el) {
            if (el.getAttribute("data-ssm-dv") !== nextDv) {
              refreshWidget(el, true);
            }
          });
        })
        .catch(function () {});
    });
  }

  document.addEventListener("DOMContentLoaded", function () {
    // QR codes are drawn in the browser, so no page address leaves the site.
    document.querySelectorAll("[data-ssm-qr]").forEach(function (el) {
      if (window.qrcode) {
        var qr = window.qrcode(0, "M");
        qr.addData(el.getAttribute("data-ssm-qr"));
        qr.make();
        el.innerHTML = qr.createSvgTag(4, 16);
      }
    });
    if (document.querySelector(".ssm-public .ssm-countdown[data-target]")) {
      updateCountdowns();
      window.setInterval(updateCountdowns, 1000);
    }

    document.addEventListener("submit", function (event) {
      var form = event.target.closest(".ssm-public [data-ssm-filter-form]");
      if (!form) {
        return;
      }
      event.preventDefault();
      var root = form.closest(".ssm-public");
      if (root) {
        applyFilters(root);
      }
    });

    document.addEventListener("click", function (event) {
      var target = event.target;
      if (!target || !target.closest) {
        return;
      }
      var todayBtn = target.closest(".ssm-public [data-ssm-today]");
      if (todayBtn) {
        var root = todayBtn.closest(".ssm-public");
        var daySel = root ? root.querySelector('[name="ssm_day"]') : null;
        if (daySel) {
          daySel.value = todayBtn.getAttribute("data-ssm-today") || "";
          applyFilters(root);
        }
        return;
      }
      var clearBtn = target.closest(".ssm-public [data-ssm-clear]");
      if (clearBtn) {
        var clearRoot = clearBtn.closest(".ssm-public");
        var form = clearRoot
          ? clearRoot.querySelector("[data-ssm-filter-form]")
          : null;
        if (form) {
          form
            .querySelectorAll("input[name], select[name]")
            .forEach(function (el) {
              el.value = "";
            });
          applyFilters(clearRoot);
        }
        return;
      }
      var refreshBtn = target.closest(".ssm-public [data-ssm-refresh]");
      if (refreshBtn) {
        var refRoot = refreshBtn.closest(".ssm-public");
        if (refRoot) {
          refreshWidget(refRoot, true);
        }
        return;
      }
      var copyBtn = target.closest(".ssm-public [data-ssm-copy]");
      if (copyBtn) {
        var copyText = copyBtn.getAttribute("data-ssm-copy") || "";
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(copyText);
          copyBtn.textContent = "Link copied";
        } else {
          window.prompt("Copy this link:", copyText);
        }
        return;
      }
      if (target.closest(".ssm-public [data-ssm-print]")) {
        window.print();
      }
    });

    var cfg = window.SSM_PUBLIC || {};
    var interval = Math.max(10000, Number(cfg.pollIntervalMs || 30000));
    if (document.querySelector('.ssm-public[data-ssm-live="1"]')) {
      window.setInterval(pollLive, interval);
    }
  });
})();
