(function () {
  function createCard(item, showMeta) {
    var card = document.createElement("article");
    card.className = "card";

    var img = document.createElement("img");
    img.src = item.cover;
    img.alt = item.alt || item.title;

    var title = document.createElement("h3");
    title.textContent = item.title;

    var genre = document.createElement("span");
    genre.className = "genre";
    genre.textContent = item.genre;

    card.appendChild(img);
    card.appendChild(title);
    card.appendChild(genre);

    if (showMeta && item.meta) {
      var meta = document.createElement("span");
      meta.className = "meta";
      meta.textContent = item.meta;
      card.appendChild(meta);
    }

    return card;
  }

  function initChipCards(config) {
    var tabs = document.getElementById(config.tabsId);
    var cardsContainer = document.getElementById(config.cardsId);

    if (!tabs || !cardsContainer) {
      return;
    }

    var buttons = tabs.querySelectorAll(config.buttonSelector);

    if (!buttons.length) {
      return;
    }

    function renderByKey(key) {
      var items = config.data[key] || [];
      cardsContainer.innerHTML = "";

      if (!items.length) {
        var emptyState = document.createElement("p");
        emptyState.className = "text-muted px-2";
        emptyState.textContent = config.emptyText;
        cardsContainer.appendChild(emptyState);
        return;
      }

      for (var i = 0; i < items.length; i++) {
        cardsContainer.appendChild(createCard(items[i], config.showMeta));
      }

      cardsContainer.scrollLeft = 0;
    }

    for (var i = 0; i < buttons.length; i++) {
      buttons[i].setAttribute(
        "aria-pressed",
        buttons[i].classList.contains("active") ? "true" : "false",
      );

      buttons[i].addEventListener("click", function () {
        for (var j = 0; j < buttons.length; j++) {
          buttons[j].classList.remove("active");
          buttons[j].setAttribute("aria-pressed", "false");
        }

        this.classList.add("active");
        this.setAttribute("aria-pressed", "true");
        renderByKey(this.getAttribute(config.keyAttr));
      });
    }

    var initialActive =
      tabs.querySelector(".chip.active[" + config.keyAttr + "]") || buttons[0];

    if (initialActive) {
      renderByKey(initialActive.getAttribute(config.keyAttr));
    }
  }

  function toCardItem(source) {
    return {
      title: source.title,
      genre: source.genre,
      cover: source.cover,
      alt: source.alt,
    };
  }

  var catalog = {
    BLACK_CLOVER: {
      title: "Black Clover",
      genre: "Action, Fantasy, and Shonen",
      cover: "img/Volume_1 (1).webp",
      alt: "Black Clover",
      tags: ["ACTION", "FANTASY", "SHONEN", "ADVENTURE"],
    },
    NARUTO: {
      title: "Naruto Shippuden",
      genre: "Action, Adventure, Fantasy, and Shonen",
      cover: "img/4598258-70.jpg",
      alt: "Naruto Shippuden",
      tags: ["ACTION", "ADVENTURE", "FANTASY", "SHONEN"],
    },
    BORUTO: {
      title: "Boruto: Two Blue Vortex",
      genre: "Action, Adventure, Fantasy, and Shonen",
      cover: "img/311926.jpg",
      alt: "Boruto: Two Blue Vortex",
      tags: ["ACTION", "ADVENTURE", "FANTASY", "SHONEN", "SCI_FI"],
    },
    JUJUTSU: {
      title: "Jujutsu Kaisen: Modulo",
      genre: "Action, Supernatural, Sci-Fi, and Shonen",
      cover: "img/Modulo_Promo_Artwork_29.webp",
      alt: "Jujutsu Kaisen: Modulo",
      tags: ["ACTION", "SUPERNATURAL", "SCI_FI", "SHONEN", "DARK_FANTASY"],
    },
    ONE_PIECE: {
      title: "One Piece",
      genre: "Adventure, Fantasy, Comedy, and Sci-Fi",
      cover: "img/Volume_1.webp",
      alt: "One Piece",
      tags: ["ADVENTURE", "FANTASY", "COMEDY", "SCI_FI", "SHONEN"],
    },
    BLEACH: {
      title: "Bleach",
      genre: "Action, Adventure, Supernatural, Fantasy, and Shonen",
      cover: "img/Bleach_(manga)_1.png",
      alt: "Bleach",
      tags: [
        "ACTION",
        "ADVENTURE",
        "SUPERNATURAL",
        "FANTASY",
        "SHONEN",
        "DARK_FANTASY",
      ],
    },
    FATE_STAY: {
      title: "Fate/Stay Night 2006",
      genre: "Fantasy, Action, and Drama",
      cover: "img/Fatemanga_1.webp",
      alt: "Fate/Stay Night 2006",
      tags: ["FANTASY", "ACTION", "DRAMA", "MYSTERY"],
    },
    UBW: {
      title: "Fate/Stay Night Unlimited Blade Works",
      genre: "Action, Fantasy, and Supernatural",
      cover: "img/Fate_Stay_Night_Unlimited_Blade_Works_Manga_Vol_01.webp",
      alt: "Fate/Stay Night Unlimited Blade Works",
      tags: ["ACTION", "FANTASY", "SUPERNATURAL", "DARK_FANTASY", "MYSTERY"],
    },
    APOCRYPHA: {
      title: "Fate/Apocrypha",
      genre: "Action-Fantasy",
      cover: "img/Fate_Apocrypha_Manga_Volume_1_Cover.webp",
      alt: "Fate/Apocrypha",
      tags: ["ACTION", "FANTASY", "HIGH_STAKES", "ADVENTURE"],
    },
    FATE_EXTRA: {
      title: "Fate/Extra",
      genre: "Action, Fantasy, and Sci-fi/Cyberpunk",
      cover: "img/Fate_Extra_Manga_Volume_1.webp",
      alt: "Fate/Extra",
      tags: ["ACTION", "FANTASY", "SCI_FI", "CYBERPUNK"],
    },
    STRANGE_FAKE: {
      title: "Fate/Strange Fake",
      genre: "Dark Fantasy, Action, and Supernatural",
      cover: "img/Fate_strange_fake_manga_Vol_1.webp",
      alt: "Fate/Strange Fake",
      tags: [
        "DARK_FANTASY",
        "ACTION",
        "SUPERNATURAL",
        "MYSTERY",
        "SUSPENSE",
        "SEINEN",
      ],
    },
    FGO: {
      title: "FGO turas realta",
      genre: "Action, Fantasy, and Sci-fi/Cyberpunk",
      cover: "img/FGO_turas_realta_Vol_1.webp",
      alt: "FGO turas realta",
      tags: ["ACTION", "FANTASY", "SCI_FI", "CYBERPUNK", "ADVENTURE"],
    },
    CLASSROOM: {
      title: "Classroom of the Elite 2nd Year",
      genre: "High-Stakes Psychological Thriller, School Drama, and Suspense",
      cover: "img/Manga_2nd_Year_Vol_01_cover.webp",
      alt: "Classroom of the Elite 2nd Year",
      tags: [
        "HIGH_STAKES",
        "PSYCHOLOGICAL_THRILLER",
        "SCHOOL_DRAMA",
        "SUSPENSE",
        "PSYCHOLOGICAL",
        "DRAMA",
        "MYSTERY",
      ],
    },
    JINSEI: {
      title: "Jinsei Gyakuten",
      genre: "Drama, Romance, Seinen, and Psychological",
      cover: "img/s-l1600.webp",
      alt: "Jinsei Gyakuten",
      tags: [
        "DRAMA",
        "ROMANCE",
        "ROMANTIS",
        "SEINEN",
        "PSYCHOLOGICAL",
        "SLICE_OF_LIFE",
      ],
    },
  };

  var catalogOrder = [
    "BLACK_CLOVER",
    "NARUTO",
    "BORUTO",
    "JUJUTSU",
    "ONE_PIECE",
    "BLEACH",
    "FATE_STAY",
    "UBW",
    "APOCRYPHA",
    "FATE_EXTRA",
    "STRANGE_FAKE",
    "FGO",
    "CLASSROOM",
    "JINSEI",
  ];

  var genreKeys = [
    "DRAMA",
    "FANTASY",
    "DARK_FANTASY",
    "SCI_FI",
    "CYBERPUNK",
    "ACTION",
    "SLICE_OF_LIFE",
    "ROMANTIS",
    "SUPERNATURAL",
    "SCHOOL_DRAMA",
    "MYSTERY",
    "PSYCHOLOGICAL_THRILLER",
    "SUSPENSE",
    "ADVENTURE",
    "SHONEN",
    "COMEDY",
    "HIGH_STAKES",
    "ROMANCE",
    "PSYCHOLOGICAL",
    "SEINEN",
  ];

  function getByGenre(genreKey) {
    var list = [];

    for (var i = 0; i < catalogOrder.length; i++) {
      var item = catalog[catalogOrder[i]];
      if (!item || !item.tags) {
        continue;
      }

      if (item.tags.indexOf(genreKey) !== -1) {
        list.push(toCardItem(item));
      }
    }

    return list;
  }

  function buildGenreMap() {
    var map = {};

    for (var i = 0; i < genreKeys.length; i++) {
      var key = genreKeys[i];
      map[key] = getByGenre(key);
    }

    return map;
  }

  function buildDayList(items) {
    var list = [];

    for (var i = 0; i < items.length; i++) {
      var source = catalog[items[i].id];
      if (!source) {
        continue;
      }

      list.push({
        title: source.title,
        genre: source.genre,
        cover: source.cover,
        alt: source.alt,
        meta: items[i].meta,
      });
    }

    return list;
  }

  var genreByCategory = buildGenreMap();

  var scheduleByDay = {
    SEN: buildDayList([
      { id: "BLACK_CLOVER", meta: "2.1JT" },
      { id: "ONE_PIECE", meta: "8.4JT" },
      { id: "NARUTO", meta: "6.9JT" },
    ]),
    SEL: buildDayList([
      { id: "JINSEI", meta: "5.3JT" },
      { id: "CLASSROOM", meta: "764.678" },
      { id: "BORUTO", meta: "1.8JT" },
    ]),
    RAB: buildDayList([
      { id: "BORUTO", meta: "1.9JT" },
      { id: "JUJUTSU", meta: "3.6JT" },
      { id: "BLEACH", meta: "2.7JT" },
    ]),
    KAM: buildDayList([
      { id: "FATE_STAY", meta: "1.2JT" },
      { id: "UBW", meta: "918.220" },
      { id: "APOCRYPHA", meta: "603.114" },
    ]),
    JUM: buildDayList([
      { id: "FATE_EXTRA", meta: "482.501" },
      { id: "STRANGE_FAKE", meta: "399.889" },
      { id: "FGO", meta: "522.440" },
    ]),
    SAB: buildDayList([
      { id: "CLASSROOM", meta: "711.402" },
      { id: "JINSEI", meta: "289.120" },
      { id: "ONE_PIECE", meta: "8.4JT" },
    ]),
    MIN: buildDayList([
      { id: "NARUTO", meta: "6.9JT" },
      { id: "BLACK_CLOVER", meta: "2.1JT" },
      { id: "BLEACH", meta: "2.7JT" },
    ]),
    SELESAI: buildDayList([
      { id: "APOCRYPHA", meta: "603.114" },
      { id: "FATE_EXTRA", meta: "482.501" },
      { id: "FGO", meta: "522.440" },
    ]),
  };

  initChipCards({
    tabsId: "genreTabs",
    cardsId: "genreCards",
    buttonSelector: ".chip[data-genre]",
    keyAttr: "data-genre",
    data: genreByCategory,
    emptyText: "Belum ada judul untuk genre ini.",
    showMeta: false,
  });

  initChipCards({
    tabsId: "dailyDayTabs",
    cardsId: "dailyCards",
    buttonSelector: ".chip.day[data-day]",
    keyAttr: "data-day",
    data: scheduleByDay,
    emptyText: "Belum ada judul untuk hari ini.",
    showMeta: true,
  });
})();
