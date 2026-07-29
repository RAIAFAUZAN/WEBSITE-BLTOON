(function () {
  var form = document.querySelector("[data-list-create-form]");
  if (!form) {
    return;
  }

  var dataScript = document.getElementById("availableTitleData");
  var availableTitles = [];
  try {
    availableTitles =
      JSON.parse(dataScript ? dataScript.textContent : "[]") || [];
  } catch (error) {
    availableTitles = [];
  }

  var selectedZone = document.querySelector("[data-selected-zone]");
  var modal = document.querySelector("[data-title-picker-modal]");
  var resultsWrap = document.querySelector("[data-title-results]");
  var searchInput = document.querySelector("[data-title-search]");
  var sortSelect = document.querySelector("[data-title-sort]");
  var selectionCount = document.querySelector("[data-title-selection-count]");
  var openPickerBtn = document.querySelector("[data-open-title-picker]");
  var closeButtons = Array.prototype.slice.call(
    document.querySelectorAll("[data-close-title-picker]"),
  );
  var viewButtons = Array.prototype.slice.call(
    document.querySelectorAll("[data-title-view]"),
  );

  var selectedLookup = {};
  var selectedOrder = [];

  function findTitleById(id) {
    for (var i = 0; i < availableTitles.length; i += 1) {
      if (parseInt(availableTitles[i].id, 10) === id) {
        return availableTitles[i];
      }
    }
    return null;
  }

  function hasSelected(id) {
    return Object.prototype.hasOwnProperty.call(selectedLookup, String(id));
  }

  function addSelected(item) {
    var id = parseInt(item && item.id ? item.id : 0, 10);
    if (id <= 0 || hasSelected(id)) {
      return;
    }

    selectedLookup[String(id)] = item;
    selectedOrder.push(id);
  }

  function removeSelected(id) {
    id = parseInt(id, 10);
    if (id <= 0 || !hasSelected(id)) {
      return;
    }

    delete selectedLookup[String(id)];
    selectedOrder = selectedOrder.filter(function (entryId) {
      return entryId !== id;
    });
  }

  function getSelectedValues() {
    var values = [];
    for (var i = 0; i < selectedOrder.length; i += 1) {
      var id = selectedOrder[i];
      if (hasSelected(id)) {
        values.push(selectedLookup[String(id)]);
      }
    }
    return values;
  }

  function selectedSize() {
    return selectedOrder.length;
  }

  function matchesSelector(element, selector) {
    if (!element || element.nodeType !== 1) {
      return false;
    }

    var matcher =
      element.matches ||
      element.msMatchesSelector ||
      element.webkitMatchesSelector;

    if (matcher) {
      return matcher.call(element, selector);
    }

    return false;
  }

  function findClosest(element, selector) {
    while (element && element.nodeType === 1) {
      if (matchesSelector(element, selector)) {
        return element;
      }
      element = element.parentElement;
    }
    return null;
  }

  Array.prototype.slice
    .call(form.querySelectorAll('input[name="manga_ids[]"]'))
    .forEach(function (input) {
      var id = parseInt(input.value, 10);
      var item = findTitleById(id);
      if (item) {
        addSelected(item);
      }
    });

  function escapeHtml(value) {
    return String(value || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function renderSelectedZone() {
    if (!selectedZone) {
      return;
    }

    if (selectedSize() === 0) {
      selectedZone.innerHTML =
        '<div class="selected-title-empty" data-selected-empty>Belum ada judul manga yang dimasukkan ke list ini.</div>';
    } else {
      var html = '<div class="selected-title-grid" data-selected-grid>';
      getSelectedValues().forEach(function (item) {
        var itemId = Number(item.id);
        var itemTitle = item.title || "M";
        var itemGenre = item.genre || "Genre belum diisi";
        var cover = item.cover_src
          ? '<img src="' +
            escapeHtml(item.cover_src) +
            '" alt="' +
            escapeHtml(itemTitle) +
            '" />'
          : '<div class="selected-title-fallback">' +
            escapeHtml(String(itemTitle).slice(0, 1)) +
            "</div>";

        html +=
          '<article class="selected-title-card" data-selected-card data-manga-id="' +
          itemId +
          '">' +
          '<input type="hidden" name="manga_ids[]" value="' +
          itemId +
          '" />' +
          '<div class="selected-title-cover">' +
          cover +
          "</div>" +
          '<div class="selected-title-copy">' +
          "<strong>" +
          escapeHtml(itemTitle) +
          "</strong>" +
          "<span>" +
          escapeHtml(itemGenre) +
          "</span>" +
          "</div>" +
          '<button type="button" class="selected-title-remove" data-remove-selected>&times;</button>' +
          "</article>";
      });
      html += "</div>";
      selectedZone.innerHTML = html;
    }

    if (selectionCount) {
      selectionCount.textContent = selectedSize() + " judul dipilih";
    }
  }

  function scoreTitle(item, query) {
    var haystack = [
      item.title || "",
      item.alternative_title || "",
      item.genre || "",
      item.synopsis || "",
    ]
      .join(" ")
      .toLowerCase();

    if (!query) {
      return 0;
    }
    if (
      String(item.title || "")
        .toLowerCase()
        .indexOf(query) === 0
    ) {
      return 100;
    }
    if (haystack.indexOf(query) !== -1) {
      return 60;
    }
    return -1;
  }

  function renderResults() {
    if (!resultsWrap) {
      return;
    }

    var query = (searchInput && searchInput.value ? searchInput.value : "")
      .trim()
      .toLowerCase();
    var sortMode = sortSelect ? sortSelect.value : "match";
    var results = availableTitles.slice();

    results = results
      .map(function (item) {
        return { item: item, score: scoreTitle(item, query) };
      })
      .filter(function (entry) {
        return query === "" ? true : entry.score >= 0;
      });

    if (sortMode === "title") {
      results.sort(function (a, b) {
        return String(a.item.title || "").localeCompare(
          String(b.item.title || ""),
        );
      });
    } else if (sortMode === "updated") {
      results.sort(function (a, b) {
        return String(b.item.updated_at || "").localeCompare(
          String(a.item.updated_at || ""),
        );
      });
    } else {
      results.sort(function (a, b) {
        if (b.score !== a.score) {
          return b.score - a.score;
        }
        return String(b.item.updated_at || "").localeCompare(
          String(a.item.updated_at || ""),
        );
      });
    }

    if (!results.length) {
      resultsWrap.innerHTML =
        '<div class="title-picker-empty">Tidak ada judul yang cocok. Coba kata kunci lain.</div>';
      return;
    }

    var html = "";
    results.forEach(function (entry) {
      var item = entry.item;
      var itemId = Number(item.id);
      var itemTitle = item.title || "M";
      var itemGenre = item.genre || "Genre belum diisi";
      var isSelected = hasSelected(itemId);
      var cover = item.cover_src
        ? '<img src="' +
          escapeHtml(item.cover_src) +
          '" alt="' +
          escapeHtml(itemTitle) +
          '" />'
        : '<div class="title-picker-fallback">' +
          escapeHtml(String(itemTitle).slice(0, 1)) +
          "</div>";

      html +=
        '<article class="title-result-card' +
        (isSelected ? " is-selected" : "") +
        '" data-title-card data-manga-id="' +
        itemId +
        '">' +
        '<div class="title-result-cover">' +
        cover +
        "</div>" +
        '<div class="title-result-copy">' +
        "<strong>" +
        escapeHtml(itemTitle) +
        "</strong>" +
        "<span>" +
        escapeHtml(itemGenre) +
        "</span>" +
        "</div>" +
        '<button type="button" class="title-result-toggle" data-toggle-title>' +
        (isSelected ? "Dipilih" : "Tambah") +
        "</button>" +
        "</article>";
    });

    resultsWrap.innerHTML = html;
  }

  function openModal() {
    if (!modal) {
      return;
    }
    modal.hidden = false;
    document.body.classList.add("modal-open");
    renderResults();
    if (searchInput) {
      searchInput.focus();
    }
  }

  function closeModal() {
    if (!modal) {
      return;
    }
    modal.hidden = true;
    document.body.classList.remove("modal-open");
  }

  if (openPickerBtn) {
    openPickerBtn.addEventListener("click", openModal);
  }

  closeButtons.forEach(function (button) {
    button.addEventListener("click", closeModal);
  });

  if (resultsWrap) {
    resultsWrap.addEventListener("click", function (event) {
      var toggleButton = findClosest(event.target, "[data-toggle-title]");
      if (!toggleButton) {
        return;
      }

      var card = findClosest(toggleButton, "[data-title-card]");
      if (!card) {
        return;
      }

      var id = parseInt(card.getAttribute("data-manga-id") || "0", 10);
      var item = findTitleById(id);
      if (!item) {
        return;
      }

      if (hasSelected(id)) {
        removeSelected(id);
      } else {
        addSelected(item);
      }
      renderSelectedZone();
      renderResults();
    });
  }

  if (selectedZone) {
    selectedZone.addEventListener("click", function (event) {
      var removeButton = findClosest(event.target, "[data-remove-selected]");
      if (!removeButton) {
        return;
      }

      var card = findClosest(removeButton, "[data-selected-card]");
      if (!card) {
        return;
      }

      var id = parseInt(card.getAttribute("data-manga-id") || "0", 10);
      if (id > 0) {
        removeSelected(id);
        renderSelectedZone();
        renderResults();
      }
    });
  }

  if (searchInput) {
    searchInput.addEventListener("input", renderResults);
  }

  if (sortSelect) {
    sortSelect.addEventListener("change", renderResults);
  }

  viewButtons.forEach(function (button) {
    button.addEventListener("click", function () {
      var mode = button.getAttribute("data-title-view") || "grid";
      viewButtons.forEach(function (btn) {
        btn.classList.toggle("is-active", btn === button);
      });
      if (resultsWrap) {
        resultsWrap.classList.toggle("is-grid", mode === "grid");
        resultsWrap.classList.toggle("is-list", mode === "list");
      }
    });
  });

  renderSelectedZone();
  renderResults();
})();
