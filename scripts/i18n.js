(function () {
  var STORAGE_KEY = "bltoon.language";
  var DEFAULT_LANG = "id";
  var supported = { id: true, en: true };
  var dictionary = {
    en: {
      "BLToon - Beranda": "BLToon - Home",
      "BLToon - Kategori": "BLToon - Categories",
      "BLToon - Populer": "BLToon - Popular",
      "BLToon - Kanvas": "BLToon - Canvas",
      Beranda: "Home",
      Original: "Original",
      Kategori: "Categories",
      Populer: "Popular",
      Kanvas: "Canvas",
      Daftar: "Register",
      Masuk: "Login",
      Profil: "Profile",
      "Ke Original": "To Original",
      "Ke Beranda": "To Home",
      "Dashboard Author": "Author Dashboard",
      "Mulai Jelajah": "Start Exploring",
      "Lihat Populer": "View Popular",
      "Lihat semua": "View all",
      "Lihat Original": "View Original",
      "Buka Original": "Open Original",
      "Buka Genre": "Open Genres",
      "Telusuri Genre": "Browse Genres",
      "Lihat Ranking": "View Ranking",
      "Cari per Genre": "Search by Genre",
      "Masuk sekarang": "Login now",
      "Masuk ke Akun": "Login to Account",
      "Daftar Gratis": "Register Free",
      "Buat Akun Gratis": "Create Free Account",
      "Saya sudah punya akun": "I already have an account",
      "Lanjut ke Original": "Continue to Original",
      "Genre belum diisi": "Genre not set",
      "Saran & Masukan": "Feedback",
      Bantuan: "Help",
      "Syarat Penggunaan": "Terms of Use",
      Privasi: "Privacy",
      "Info Iklan": "Advertising",
      "Pilih Bahasa": "Choose Language",
      "Beranda BLToon": "BLToon Home",
      "Satu pintu buat nemu manga yang pas.":
        "One gateway to find the right manga.",
      "Cek rute utama BLToon tanpa terasa penuh: rilisan terbaru, genre favorit, judul yang lagi ramai, dan karya Kanvas dalam satu halaman yang lebih rapi.":
        "Browse BLToon's main routes without the clutter: latest releases, favorite genres, trending titles, and Canvas works in one cleaner page.",
      "Mau daftar atau masuk akun? Buka": "Want to sign up or log in? Open",
      "halaman Welcome": "the Welcome page",
      "yang lebih fokus.": "for a more focused flow.",
      "jalur utama": "main routes",
      "update chapter": "chapter updates",
      "rilis langsung": "direct releases",
      "Preview bacaan": "Reading preview",
      "Mulai dari yang viral, lanjut ke genre yang kamu suka.":
        "Start with what's viral, then continue to the genres you like.",
      "Jelajahi judul, genre, dan chapter list.":
        "Explore titles, genres, and chapter lists.",
      "Jalur cepat": "Quick route",
      "Pilih tujuan bacamu": "Choose your reading path",
      "Homepage utama untuk rilis terbaru dan jadwal harian.":
        "The main homepage for latest releases and daily schedules.",
      "Cari manga berdasarkan genre yang benar-benar tersedia.":
        "Find manga by genres that are actually available.",
      "Lihat judul yang paling ramai dibaca dan lagi naik.":
        "See titles that are widely read and rising.",
      "Temukan karya yang terasa lebih fresh dan personal.":
        "Discover works that feel fresher and more personal.",
      "Genre awal": "Starter genres",
      "Mulai dari kategori": "Start from categories",
      "Judul viral tetap gampang ditemukan": "Viral titles stay easy to find",
      "Filter bacaan tanpa harus nebak genre":
        "Filter reads without guessing the genre",
      "Kenapa beranda ini": "Why this homepage",
      "Lebih enak buat orientasi": "Easier for orientation",
      "Tidak langsung memaksa login": "Does not force login right away",
      "Kamu bisa lihat jalur utama BLToon dulu, baru masuk akun saat memang sudah ingin menyimpan progres atau komentar.":
        "You can see BLToon's main routes first, then log in when you want to save progress or comment.",
      "Lebih pendek dan tidak berisik": "Shorter and less noisy",
      "Tiap section punya tujuan jelas, jadi halaman tidak terasa seperti daftar kartu panjang yang bikin capek dilihat.":
        "Each section has a clear purpose, so the page does not feel like a tiring stack of cards.",
      "Nyambung ke halaman utama lain": "Connected to the other main pages",
      "Beranda ini jadi pintu masuk, sedangkan Original, Kategori, Populer, dan Kanvas tetap punya fokus masing-masing.":
        "This homepage works as an entry point, while Original, Categories, Popular, and Canvas keep their own focus.",
      "Welcome to BLToon": "Welcome to BLToon",
      "Masuk, daftar, lalu lanjut baca dengan profil yang sinkron.":
        "Log in, register, then continue reading with a synced profile.",
      Email: "Email",
      Username: "Username",
      "Nomor Telepon": "Phone Number",
      "Google / X": "Google / X",
      "Setelah login, semuanya terasa lebih personal":
        "After login, everything feels more personal",
      "Profil sinkron di semua halaman": "Synced profile across pages",
      "Interaksi komentar lebih hidup": "More lively comment interactions",
      "Dashboard sesuai peran": "Dashboard based on role",
      "Masih mau lihat-lihat dulu?": "Still want to look around first?",
      "Beranda tetap jadi tempat terbaik untuk eksplorasi.":
        "The homepage is still the best place to explore.",
      "Original BLToon": "BLToon Original",
      "Temukan Serial Komik atau Manga Favoritmu":
        "Find Your Favorite Comic or Manga Series",
      "Baca ribuan komik dari berbagai genre. Update setiap hari.":
        "Read thousands of comics across genres. Updated every day.",
      "Pilihan Hari Ini": "Today's Pick",
      "Manga Anime Yang Tranding & Viral": "Trending & Viral Anime Manga",
      "Serial Manga Anime populer berdasarkan kategori":
        "Popular anime manga series by category",
      "Serial Manga Anime Terbaru Untukmu": "Latest Anime Manga Series For You",
      "Jadwal Harian": "Daily Schedule",
      "Mau baca episode baru duluan?": "Want to read new episodes earlier?",
      "Tinggal scan QR code ini!": "Just scan this QR code!",
      "Kategori BLToon": "BLToon Categories",
      "Temukan bacaan dari genre yang paling cocok dengan mood kamu.":
        "Find reads from genres that best fit your mood.",
      "Filter dinamis": "Dynamic filter",
      Eksplorasi: "Explore",
      "Katalog genre BLToon": "BLToon genre catalog",
      Popularitas: "Popularity",
      "Berdasarkan Jumlah Like": "By Like Count",
      "Berdasarkan Tanggal": "By Date",
      "Populer BLToon": "BLToon Popular",
      "Lihat judul yang sedang paling ramai dibaca sekarang.":
        "See the titles everyone is reading right now.",
      "Judul panas": "Hot titles",
      Ranking: "Ranking",
      "Judul yang lagi meledak": "Titles blowing up right now",
      "Kanvas BLToon": "BLToon Canvas",
      "Temukan karya yang lebih bebas, liar, dan eksperimental.":
        "Discover freer, bolder, and more experimental works.",
      "Kanvas picks": "Canvas picks",
      Filter: "Filter",
      "Pilih mood bacaanmu": "Choose your reading mood",
      "Pilihan Redaksi": "Editor's Picks",
      Rekomendasi: "Recommendations",
      "Minggu Ini": "This Week",
      "Terpopuler Minggu Ini": "Most Popular This Week",
      "Kurasi Genre": "Genre Curation",
      "Populer berdasarkan Kategori": "Popular by Category",
      "Kategori lain": "Other categories",
      Fantasi: "Fantasy",
      Komedi: "Comedy",
      Aksi: "Action",
      Romantis: "Romance",
      Kerajaan: "Royal",
      Horor: "Horror",
      "Slice of life": "Slice of life",
      Supernatural: "Supernatural",
      "Sci-Fi": "Sci-Fi",
      Selesai: "Completed",
      SEN: "MON",
      SEL: "TUE",
      RAB: "WED",
      KAM: "THU",
      JUM: "FRI",
      SAB: "SAT",
      MIN: "SUN",
    },
  };

  function normalize(value) {
    return String(value || "")
      .replace(/\s+/g, " ")
      .trim();
  }

  function getLanguage() {
    var saved = "";
    try {
      saved = localStorage.getItem(STORAGE_KEY) || DEFAULT_LANG;
    } catch (error) {
      saved = DEFAULT_LANG;
    }
    return supported[saved] ? saved : DEFAULT_LANG;
  }

  function translate(key, lang) {
    if (lang === DEFAULT_LANG) {
      return key;
    }
    return dictionary[lang] && dictionary[lang][key]
      ? dictionary[lang][key]
      : key;
  }

  function rememberTextNode(node) {
    if (typeof node.__bltoonSourceText !== "string") {
      node.__bltoonSourceText = node.nodeValue;
    }
  }

  function rememberAttribute(element, name) {
    if (!element.__bltoonI18nAttrs) {
      element.__bltoonI18nAttrs = {};
    }
    if (typeof element.__bltoonI18nAttrs[name] !== "string") {
      element.__bltoonI18nAttrs[name] = element.getAttribute(name) || "";
    }
    return element.__bltoonI18nAttrs[name];
  }

  function shouldSkipTextNode(node) {
    var parent = node.parentElement;
    if (!parent) {
      return true;
    }
    return Boolean(
      parent.closest("script, style, noscript, textarea, code, pre"),
    );
  }

  function applyLanguage(lang) {
    var currentLang = supported[lang] ? lang : DEFAULT_LANG;
    window.__bltoonI18nApplying = true;

    var baseTitle =
      document.documentElement.__bltoonI18nTitle || document.title;
    document.documentElement.__bltoonI18nTitle = baseTitle;
    document.title = translate(normalize(baseTitle), currentLang);
    document.documentElement.setAttribute("lang", currentLang);

    var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    var node = walker.nextNode();
    while (node) {
      if (!shouldSkipTextNode(node)) {
        rememberTextNode(node);
        var source = node.__bltoonSourceText;
        var key = normalize(source);
        var translated = translate(key, currentLang);
        if (currentLang === DEFAULT_LANG) {
          node.nodeValue = source;
        } else if (key && translated !== key) {
          node.nodeValue = translated;
        }
      }
      node = walker.nextNode();
    }

    Array.prototype.forEach.call(
      document.querySelectorAll("[placeholder], [aria-label], [title]"),
      function (element) {
        ["placeholder", "aria-label", "title"].forEach(function (attr) {
          if (!element.hasAttribute(attr)) {
            return;
          }
          var source = rememberAttribute(element, attr);
          element.setAttribute(attr, translate(normalize(source), currentLang));
        });
      },
    );

    Array.prototype.forEach.call(
      document.querySelectorAll(".lang-select"),
      function (select) {
        select.value = currentLang;
      },
    );

    window.__bltoonI18nApplying = false;
  }

  function setLanguage(lang) {
    var next = supported[lang] ? lang : DEFAULT_LANG;
    try {
      localStorage.setItem(STORAGE_KEY, next);
    } catch (error) {
      // Keep the UI translated even if browser storage is blocked.
    }
    applyLanguage(next);
  }

  function refreshLanguageSoon(delay) {
    window.setTimeout(function () {
      applyLanguage(getLanguage());
    }, delay || 0);
  }

  function setupLanguageSelects() {
    Array.prototype.forEach.call(
      document.querySelectorAll(".lang-select"),
      function (select) {
        select.value = getLanguage();
        select.addEventListener("change", function () {
          setLanguage(select.value);
        });
      },
    );
  }

  document.addEventListener("DOMContentLoaded", function () {
    setupLanguageSelects();
    applyLanguage(getLanguage());

    if (window.MutationObserver) {
      var scheduled = false;
      var observer = new MutationObserver(function () {
        if (window.__bltoonI18nApplying || scheduled) {
          return;
        }
        scheduled = true;
        window.setTimeout(function () {
          scheduled = false;
          applyLanguage(getLanguage());
        }, 40);
      });

      observer.observe(document.body, {
        childList: true,
        subtree: true,
        characterData: true,
      });
    }
  });

  window.addEventListener("pageshow", function () {
    refreshLanguageSoon(0);
    refreshLanguageSoon(120);
  });

  window.addEventListener("focus", function () {
    refreshLanguageSoon(0);
  });

  window.addEventListener("storage", function (event) {
    if (event.key === STORAGE_KEY) {
      refreshLanguageSoon(0);
    }
  });

  window.BLToonI18n = {
    apply: applyLanguage,
    getLanguage: getLanguage,
    setLanguage: setLanguage,
  };
})();
