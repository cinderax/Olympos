(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", function () {
    if (typeof wp !== "undefined" && wp.media) {
      document
        .querySelectorAll(".ssm-media-button")
        .forEach(function (selectButton) {
          var key = selectButton.getAttribute("data-target");
          var previewId = selectButton.getAttribute("data-preview");
          var field = document.getElementById("ssm-" + key);
          var preview = document.getElementById(previewId);
          var frame = null;
          selectButton.addEventListener("click", function (event) {
            event.preventDefault();
            if (!frame) {
              frame = wp.media({
                title: "Choose image",
                button: { text: "Use this image" },
                library: { type: "ann-attachment" === key ? "" : "image" },
                multiple: false,
              });
              frame.on("select", function () {
                var attachment = frame
                  .state()
                  .get("selection")
                  .first()
                  .toJSON();
                field.value = attachment.id;
                var url =
                  attachment.sizes && attachment.sizes.thumbnail
                    ? attachment.sizes.thumbnail.url
                    : attachment.url;
                var image = document.createElement("img");
                image.src = url;
                image.alt = "";
                preview.innerHTML = "";
                preview.appendChild(image);
              });
            }
            frame.open();
          });
          var clearButton = document.querySelector(
            '.ssm-media-clear[data-target="' + key + '"]',
          );
          if (clearButton) {
            clearButton.addEventListener("click", function (event) {
              event.preventDefault();
              field.value = "0";
              preview.innerHTML = "";
            });
          }
        });
    }
    var selectButton = document.querySelector(".ssm-emblem-select");
    if (!selectButton || typeof wp === "undefined" || !wp.media) {
      return;
    }
    var field = document.getElementById("ssm-emblem-id");
    var preview = document.getElementById("ssm-emblem-preview");
    var clearButton = document.querySelector(".ssm-emblem-clear");
    var frame = null;

    selectButton.addEventListener("click", function (event) {
      event.preventDefault();
      if (!frame) {
        frame = wp.media({
          title: "Choose house emblem",
          button: { text: "Use this image" },
          library: { type: "image" },
          multiple: false,
        });
        frame.on("select", function () {
          var attachment = frame.state().get("selection").first().toJSON();
          field.value = attachment.id;
          var url =
            attachment.sizes && attachment.sizes.thumbnail
              ? attachment.sizes.thumbnail.url
              : attachment.url;
          var image = document.createElement("img");
          image.src = url;
          image.alt = "";
          preview.innerHTML = "";
          preview.appendChild(image);
        });
      }
      frame.open();
    });

    if (clearButton) {
      clearButton.addEventListener("click", function (event) {
        event.preventDefault();
        field.value = "0";
        preview.innerHTML = "";
      });
    }
  });
})();
