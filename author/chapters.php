<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/_common.php';

$currentUser = author_require_user($mysqli);
author_ensure_manga_table($mysqli);
author_ensure_chapter_table($mysqli);
author_ensure_chapter_pages_table($mysqli);

function chapter_fmt_datetime(?string $raw): string
{
    $text = trim((string)$raw);
    if ($text === '') {
        return '-';
    }

    $ts = strtotime($text);
    if ($ts === false) {
        return $text;
    }

    return date('d M Y, H:i', $ts);
}

$uid = (int)$currentUser['id'];
$mangaId = (int)($_GET['manga_id'] ?? 0);
$msg = trim((string)($_GET['msg'] ?? ''));
$msgType = strtolower(trim((string)($_GET['msg_type'] ?? 'success')));
if (!in_array($msgType, ['success', 'danger', 'warning', 'info'], true)) {
    $msgType = 'success';
}

if ($mangaId <= 0) {
    header('Location: index.php?msg=' . rawurlencode('Manga tidak ditemukan') . '&msg_type=danger');
    exit;
}

$stmtManga = $mysqli->prepare('SELECT id,title,alternative_title,status,genre,cover_url,updated_at,created_at FROM mangas WHERE id=? AND author_id=? LIMIT 1');
$stmtManga->bind_param('ii', $mangaId, $uid);
$stmtManga->execute();
$manga = $stmtManga->get_result()->fetch_assoc();

if (!$manga) {
    header('Location: index.php?msg=' . rawurlencode('Manga tidak ditemukan') . '&msg_type=danger');
    exit;
}

$chapters = [];
$stmtChapters = $mysqli->prepare('SELECT c.id, c.chapter_number, c.chapter_title, c.published_at, c.views_count, c.updated_at, COALESCE(p.total_pages, 0) AS total_pages FROM manga_chapters c LEFT JOIN (SELECT chapter_id, COUNT(*) AS total_pages FROM manga_chapter_pages GROUP BY chapter_id) p ON p.chapter_id = c.id WHERE c.manga_id=? AND c.author_id=? ORDER BY c.published_at DESC, c.id DESC');
$stmtChapters->bind_param('ii', $mangaId, $uid);
$stmtChapters->execute();
$res = $stmtChapters->get_result();
while ($row = $res->fetch_assoc()) {
    $chapters[] = $row;
}

$coverSrc = author_cover_src($manga['cover_url'] ?? '');
$genreList = array_values(array_filter(array_map('trim', explode(',', (string)($manga['genre'] ?? '')))));
$totalPages = 0;
$highestViews = 0;
foreach ($chapters as $chapter) {
    $totalPages += (int)($chapter['total_pages'] ?? 0);
    $highestViews = max($highestViews, (int)($chapter['views_count'] ?? 0));
}
$latestReleaseLabel = $chapters ? chapter_fmt_datetime((string)$chapters[0]['published_at']) : 'Belum ada chapter';
$statusLabel = ucfirst((string)($manga['status'] ?? 'draft'));
$phpMaxFileUploads = (int)ini_get('max_file_uploads');
if ($phpMaxFileUploads <= 0) {
    $phpMaxFileUploads = 20;
}
$chapterUploadBatchLimit = max(1, min(20, $phpMaxFileUploads));
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />

    <title>Rilis Chapter - <?php echo htmlspecialchars((string)$manga['title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../style.css?v=20260416-chapter-uploader-1" />
      <script src="../scripts/ui_motion.js?v=20260511-backfix-1" defer></script>
  </head>
  <body>
    <div class="k-app dashboard-page chapter-dashboard">
      <header class="site-header">
        <div class="container header-inner">
          <div class="brand"><a class="logo" href="../index.html">BLToon</a></div>
          <nav class="main-nav">
            <a href="../home.html">Home</a>
            <a href="index.php">Author</a>
          </nav>
          <div class="header-actions">
            <a class="btn btn-outline" href="../auth/profile.php">Profil</a>
            <a class="btn btn-solid" href="../auth/logout.php">Keluar</a>
          </div>
        </div>
      </header>

      <section class="section dashboard-section">
        <div class="container dashboard-shell">
          <div class="chapter-hero-card mb-4">
            <div class="chapter-hero-cover">
              <?php if ($coverSrc !== ''): ?>
                <img src="<?php echo htmlspecialchars($coverSrc); ?>" alt="Cover <?php echo htmlspecialchars((string)$manga['title']); ?>" />
              <?php else: ?>
                <div class="chapter-cover-fallback">No Cover</div>
              <?php endif; ?>
            </div>
            <div class="chapter-hero-copy">
              <span class="chapter-eyebrow">Release Center</span>
              <h1><?php echo htmlspecialchars((string)$manga['title']); ?></h1>
              <?php if (!empty($manga['alternative_title'])): ?>
                <p class="chapter-alt-title"><?php echo htmlspecialchars((string)$manga['alternative_title']); ?></p>
              <?php endif; ?>

              <div class="chapter-hero-meta">
                <span class="chapter-meta-pill">Status: <?php echo htmlspecialchars($statusLabel); ?></span>
                <span class="chapter-meta-pill">Total chapter: <?php echo count($chapters); ?></span>
                <span class="chapter-meta-pill">Total halaman: <?php echo $totalPages; ?></span>
                <span class="chapter-meta-pill">Update manga: <?php echo htmlspecialchars(chapter_fmt_datetime((string)($manga['updated_at'] ?? ''))); ?></span>
              </div>

              <?php if ($genreList): ?>
                <div class="chapter-genre-list">
                  <?php foreach ($genreList as $genre): ?>
                    <span class="chapter-genre-pill"><?php echo htmlspecialchars($genre); ?></span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <div class="chapter-hero-actions">
                <a class="btn btn-outline-dark" href="index.php">Kembali ke Dashboard</a>
                <a class="btn btn-dark" href="../manga.php?id=<?php echo (int)$mangaId; ?>">Lihat Halaman Manga</a>
              </div>
            </div>
          </div>

          <?php if ($msg !== ''): ?>
            <div class="alert alert-<?php echo htmlspecialchars($msgType); ?> mb-4">
              <?php echo htmlspecialchars($msg); ?>
            </div>
          <?php endif; ?>

          <div class="row g-3 mb-4 dash-stats">
            <div class="col-12 col-md-3">
              <div class="card p-3 dash-card">
                <div class="text-muted small">Total Chapter</div>
                <div class="h4 m-0"><?php echo count($chapters); ?></div>
              </div>
            </div>
            <div class="col-12 col-md-3">
              <div class="card p-3 dash-card">
                <div class="text-muted small">Total Halaman</div>
                <div class="h4 m-0"><?php echo $totalPages; ?></div>
              </div>
            </div>
            <div class="col-12 col-md-3">
              <div class="card p-3 dash-card">
                <div class="text-muted small">Rilis Terbaru</div>
                <div class="h6 m-0"><?php echo htmlspecialchars($latestReleaseLabel); ?></div>
              </div>
            </div>
            <div class="col-12 col-md-3">
              <div class="card p-3 dash-card">
                <div class="text-muted small">View Chapter Tertinggi</div>
                <div class="h4 m-0"><?php echo number_format($highestViews); ?></div>
              </div>
            </div>
          </div>

          <div class="row g-4 dash-main">
            <div class="col-12 col-xl-8 order-xl-2">
              <div class="card dash-card chapter-form-card">
                <div class="chapter-card-head">
                  <div>
                    <h5 class="mb-1">Rilis Chapter Baru</h5>
                    <p class="text-muted mb-0">Isi detail chapter dan upload halaman sekaligus.</p>
                  </div>
                </div>
                <div class="chapter-card-body">
                  <form method="post" action="chapter_action.php" enctype="multipart/form-data" class="chapter-release-form">
                    <input type="hidden" name="action" value="create" />
                    <input type="hidden" name="manga_id" value="<?php echo (int)$mangaId; ?>" />

                    <div class="mb-3">
                      <label class="form-label">Nomor Chapter</label>
                      <input type="text" name="chapter_number" class="form-control" required placeholder="Contoh: 1 / 12 / 12.5" />
                    </div>

                    <div class="mb-3">
                      <label class="form-label">Judul Chapter</label>
                      <input type="text" name="chapter_title" class="form-control" required placeholder="Contoh: Awal Pertarungan" />
                    </div>

                    <div class="mb-3">
                      <label class="form-label">Tanggal Rilis</label>
                      <input type="datetime-local" name="published_at" class="form-control" />
                    </div>

                    <div class="mb-3">
                      <label class="form-label">Upload Halaman Chapter</label>
                      <div class="chapter-uploader" data-chapter-uploader>
                        <input type="file" name="chapter_pages[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden data-role="input-files" />
                        <input type="file" name="chapter_pages_folder[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple webkitdirectory directory hidden data-role="input-folder" />
                        <input type="hidden" name="chapter_pages_order" value="" data-role="input-order" />

                        <div class="chapter-uploader-panel">
                          <div class="chapter-uploader-copy">
                            <strong>Upload banyak gambar sekaligus</strong>
                            <p class="mb-0">Kamu bisa pilih banyak file image atau langsung satu folder chapter yang isinya halaman 001, 002, 003, dan seterusnya.</p>
                          </div>
                          <div class="chapter-uploader-actions">
                            <button type="button" class="btn btn-dark btn-sm" data-role="pick-files">Pilih Banyak Gambar</button>
                            <button type="button" class="btn btn-outline-dark btn-sm" data-role="pick-folder">Pilih Folder Chapter</button>
                            <button type="button" class="btn btn-link btn-sm d-none" data-role="clear">Reset</button>
                          </div>
                        </div>

                        <div class="chapter-uploader-summary" data-role="summary">
                          Belum ada gambar yang dipilih.
                        </div>
                        <div class="chapter-uploader-list d-none" data-role="list"></div>
                      </div>
                      <div class="form-text">Format: JPG, PNG, WEBP, GIF. Maksimal 8MB per file, dan maksimal 120 halaman per upload.</div>
                    </div>

                    <button class="btn btn-dark w-100" type="submit">Rilis Chapter Sekarang</button>
                  </form>

                  <div class="chapter-upload-tips">
                    <strong>Tips upload yang aman:</strong>
                    <ul>
                      <li>Urutkan nama file sebelum dipilih, misalnya `001`, `002`, `003`.</li>
                      <li>Kalau belum siap semua halaman, chapter tetap bisa dibuat lalu upload tambahan dari daftar chapter.</li>
                      <li>Jangan campur gambar chapter yang berbeda dalam satu upload.</li>
                    </ul>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-12 col-xl-4 order-xl-1">
              <div class="card dash-card chapter-list-card">
                <div class="chapter-card-head chapter-card-head-spread">
                  <div>
                    <h5 class="mb-1">Daftar Chapter Kamu</h5>
                    <p class="text-muted mb-0">Tambah halaman baru, cek statistik, atau hapus chapter yang tidak dipakai.</p>
                  </div>
                  <span class="chapter-list-counter"><?php echo count($chapters); ?> chapter</span>
                </div>
                <div class="chapter-card-body">
                  <?php if (!$chapters): ?>
                    <div class="chapter-empty-state">
                      <strong>Belum ada chapter.</strong>
                      <p class="mb-0">Mulai dari form rilis chapter, lalu upload halaman chapter pertamamu.</p>
                    </div>
                  <?php else: ?>
                    <div class="chapter-item-list">
                      <?php foreach ($chapters as $ch): ?>
                        <article class="chapter-item">
                          <div class="chapter-item-top">
                            <div>
                              <div class="chapter-item-overline">Chapter <?php echo htmlspecialchars((string)$ch['chapter_number']); ?></div>
                              <h6><?php echo htmlspecialchars((string)$ch['chapter_title']); ?></h6>
                            </div>
                            <span class="chapter-pages-badge"><?php echo (int)($ch['total_pages'] ?? 0); ?> halaman</span>
                          </div>

                          <div class="chapter-item-meta">
                            <span>Rilis: <?php echo htmlspecialchars(chapter_fmt_datetime((string)$ch['published_at'])); ?></span>
                            <span>View: <?php echo number_format((int)($ch['views_count'] ?? 0)); ?></span>
                            <span>Update: <?php echo htmlspecialchars(chapter_fmt_datetime((string)($ch['updated_at'] ?? ''))); ?></span>
                          </div>

                          <details class="chapter-manage-panel">
                            <summary>Tambah halaman lagi</summary>
                            <form method="post" action="chapter_action.php" enctype="multipart/form-data" class="chapter-append-form">
                              <input type="hidden" name="action" value="append_pages" />
                              <input type="hidden" name="manga_id" value="<?php echo (int)$mangaId; ?>" />
                              <input type="hidden" name="chapter_id" value="<?php echo (int)$ch['id']; ?>" />

                              <div class="mb-2">
                                <label class="form-label">Upload halaman tambahan</label>
                                <div class="chapter-uploader chapter-uploader-compact" data-chapter-uploader>
                                  <input type="file" name="chapter_pages[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden data-role="input-files" />
                                  <input type="file" name="chapter_pages_folder[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple webkitdirectory directory hidden data-role="input-folder" />
                                  <input type="hidden" name="chapter_pages_order" value="" data-role="input-order" />

                                  <div class="chapter-uploader-panel">
                                    <div class="chapter-uploader-copy">
                                      <strong>Tambah banyak halaman sekaligus</strong>
                                      <p class="mb-0">Pilih banyak gambar atau satu folder chapter, lalu file akan ditambahkan ke urutan paling akhir.</p>
                                    </div>
                                    <div class="chapter-uploader-actions">
                                      <button type="button" class="btn btn-dark btn-sm" data-role="pick-files">Pilih Gambar</button>
                                      <button type="button" class="btn btn-outline-dark btn-sm" data-role="pick-folder">Pilih Folder</button>
                                      <button type="button" class="btn btn-link btn-sm d-none" data-role="clear">Reset</button>
                                    </div>
                                  </div>

                                  <div class="chapter-uploader-summary" data-role="summary">
                                    Belum ada gambar tambahan yang dipilih.
                                  </div>
                                  <div class="chapter-uploader-list d-none" data-role="list"></div>
                                </div>
                                <div class="form-text">File baru akan ditambahkan di urutan paling akhir chapter ini.</div>
                              </div>
                              <button class="btn btn-outline-dark btn-sm" type="submit">Upload Halaman Tambahan</button>
                            </form>
                          </details>

                          <div class="chapter-item-actions">
                            <a class="btn btn-outline-secondary btn-sm" href="../manga.php?id=<?php echo (int)$mangaId; ?>#chapter-list">Lihat di Manga</a>
                            <form method="post" action="chapter_action.php" class="d-inline" onsubmit="return confirm('Hapus chapter ini beserta semua halaman upload?');">
                              <input type="hidden" name="action" value="delete" />
                              <input type="hidden" name="manga_id" value="<?php echo (int)$mangaId; ?>" />
                              <input type="hidden" name="chapter_id" value="<?php echo (int)$ch['id']; ?>" />
                              <button class="btn btn-outline-danger btn-sm" type="submit">Hapus Chapter</button>
                            </form>
                          </div>
                        </article>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>
    </div>
    <script>
      (function () {
        var maxFilesPerRequest = <?php echo (int)$chapterUploadBatchLimit; ?>;
        var maxBytesPerBatch = 28 * 1024 * 1024;

        function formatSize(bytes) {
          if (!bytes || bytes < 1024) return (bytes || 0) + " B";
          var kb = bytes / 1024;
          if (kb < 1024) return kb.toFixed(kb >= 100 ? 0 : 1) + " KB";
          var mb = kb / 1024;
          return mb.toFixed(mb >= 100 ? 0 : 1) + " MB";
        }

        function toArray(fileList) {
          return Array.prototype.slice.call(fileList || []);
        }

        function basename(path) {
          return String(path || "").split("/").pop().split("\\").pop();
        }

        function sourcePath(file) {
          return (
            file.webkitRelativePath ||
            file.relativePath ||
            file.name ||
            ""
          );
        }

        function naturalSort(a, b) {
          var aPath = sourcePath(a);
          var bPath = sourcePath(b);
          var byPath = aPath.localeCompare(bPath, undefined, {
            numeric: true,
            sensitivity: "base",
          });
          if (byPath !== 0) return byPath;
          return basename(a.name).localeCompare(basename(b.name), undefined, {
            numeric: true,
            sensitivity: "base",
          });
        }

        function findParentForm(node) {
          var current = node;
          while (current && current.tagName) {
            if (String(current.tagName).toLowerCase() === "form") {
              return current;
            }
            current = current.parentNode;
          }
          return null;
        }

        function getUploaderFiles(inputFiles, inputFolder) {
          var files = toArray(inputFiles ? inputFiles.files : []);
          var folderFiles = toArray(inputFolder ? inputFolder.files : []);
          return files.concat(folderFiles).sort(naturalSort);
        }

        function makeBatches(files) {
          var batches = [];
          var current = [];
          var currentBytes = 0;

          files.forEach(function (file) {
            var fileBytes = file.size || 0;
            var reachedCountLimit = current.length >= maxFilesPerRequest;
            var reachedSizeLimit =
              current.length > 0 && currentBytes + fileBytes > maxBytesPerBatch;

            if (reachedCountLimit || reachedSizeLimit) {
              batches.push(current);
              current = [];
              currentBytes = 0;
            }

            current.push(file);
            currentBytes += fileBytes;
          });

          if (current.length) {
            batches.push(current);
          }

          return batches;
        }

        function fillOrderInput(orderInput, files) {
          if (!orderInput) return;
          orderInput.value = JSON.stringify(
            files.map(function (file) {
              return sourcePath(file);
            })
          );
        }

        function appendFormFields(form, formData) {
          form.querySelectorAll("input, select, textarea").forEach(function (field) {
            var type = String(field.type || "").toLowerCase();
            if (!field.name || type === "file") return;
            if ((type === "checkbox" || type === "radio") && !field.checked) return;
            if (field.name === "chapter_pages_order") return;
            formData.append(field.name, field.value);
          });
        }

        function setFormBusy(form, busy, label) {
          form.querySelectorAll("button, input, select, textarea").forEach(function (field) {
            field.disabled = busy;
          });

          var submitButton = form.querySelector('button[type="submit"]');
          if (!submitButton) return;
          if (!submitButton.dataset.originalText) {
            submitButton.dataset.originalText = submitButton.textContent;
          }
          submitButton.textContent = busy
            ? label || "Mengupload..."
            : submitButton.dataset.originalText;
        }

        function parseJsonResponse(response) {
          return response.text().then(function (text) {
            var data = null;
            try {
              data = JSON.parse(text);
            } catch (error) {
              throw new Error(
                "Server mengirim respons yang tidak valid. Coba ulangi upload."
              );
            }

            if (!response.ok || !data.ok) {
              throw new Error(data.message || "Upload chapter gagal.");
            }

            return data;
          });
        }

        function uploadBatch(form, batch, batchIndex, chapterId) {
          var uploadData = new window.FormData();
          appendFormFields(form, uploadData);
          uploadData.append("ajax", "1");
          uploadData.set("chapter_pages_order", JSON.stringify(batch.map(sourcePath)));

          if (chapterId) {
            uploadData.set("action", "append_pages");
            uploadData.set("chapter_id", chapterId);
          }

          batch.forEach(function (file) {
            uploadData.append("chapter_pages[]", file, file.name || basename(sourcePath(file)));
          });

          var requestOptions = {};
          requestOptions.method = "POST";
          requestOptions.body = uploadData;
          requestOptions.credentials = "same-origin";
          requestOptions.headers = {};
          requestOptions.headers["X-Requested-With"] = "XMLHttpRequest";

          return window
            .fetch(form.getAttribute("action") || "chapter_action.php", requestOptions)
            .then(parseJsonResponse);
        }

        function uploadInBatches(form, uploader, files, summary) {
          var batches = makeBatches(files);
          var originalAction = (form.querySelector('[name="action"]') || {}).value || "";
          var isCreate = originalAction === "create";
          var chapterIdField = form.querySelector('[name="chapter_id"]');
          var chapterId = chapterIdField ? chapterIdField.value : "";
          var mangaIdField = form.querySelector('[name="manga_id"]');
          var mangaId = mangaIdField ? mangaIdField.value : "";
          var uploadedCount = 0;

          setFormBusy(form, true, "Mengupload batch...");
          summary.textContent =
            "Mengupload " +
            files.length +
            " halaman dalam " +
            batches.length +
            " batch supaya tidak terpotong batas 20 file PHP.";

          return batches
            .reduce(function (chain, batch, index) {
              return chain.then(function () {
                summary.textContent =
                  "Mengupload batch " +
                  (index + 1) +
                  "/" +
                  batches.length +
                  " (" +
                  batch.length +
                  " file)...";

                return uploadBatch(form, batch, index, isCreate && index === 0 ? "" : chapterId).then(function (data) {
                  uploadedCount += Number(data.count || 0);
                  if (isCreate && index === 0) {
                    chapterId = String(data.chapter_id || "");
                    if (!chapterId) {
                      throw new Error("Chapter berhasil dibuat, tapi ID chapter tidak terbaca.");
                    }
                  }
                });
              });
            }, Promise.resolve())
            .then(function () {
              var message = isCreate
                ? "Chapter berhasil dirilis dengan " + uploadedCount + " halaman."
                : uploadedCount + " halaman baru berhasil ditambahkan ke chapter.";
              window.location.href =
                "chapters.php?manga_id=" +
                encodeURIComponent(mangaId) +
                "&msg=" +
                encodeURIComponent(message) +
                "&msg_type=success";
            })
            .catch(function (error) {
              summary.textContent = error.message || "Upload chapter gagal.";
              alert(error.message || "Upload chapter gagal.");
              setFormBusy(form, false);
            });
        }

        document.querySelectorAll("[data-chapter-uploader]").forEach(function (uploader) {
          var inputFiles = uploader.querySelector('[data-role="input-files"]');
          var inputFolder = uploader.querySelector('[data-role="input-folder"]');
          var pickFiles = uploader.querySelector('[data-role="pick-files"]');
          var pickFolder = uploader.querySelector('[data-role="pick-folder"]');
          var clearBtn = uploader.querySelector('[data-role="clear"]');
          var orderInput = uploader.querySelector('[data-role="input-order"]');
          var summary = uploader.querySelector('[data-role="summary"]');
          var list = uploader.querySelector('[data-role="list"]');

          function render() {
            var allFiles = getUploaderFiles(inputFiles, inputFolder);
            var totalBytes = allFiles.reduce(function (sum, file) {
              return sum + (file.size || 0);
            }, 0);

            if (!allFiles.length) {
              if (orderInput) orderInput.value = "";
              summary.textContent = uploader.classList.contains("chapter-uploader-compact")
                ? "Belum ada gambar tambahan yang dipilih."
                : "Belum ada gambar yang dipilih.";
              list.innerHTML = "";
              list.classList.add("d-none");
              clearBtn.classList.add("d-none");
              return;
            }

            var batches = makeBatches(allFiles);
            summary.textContent =
              allFiles.length +
              " file siap diupload (" +
              formatSize(totalBytes) +
              "). File akan diurutkan mengikuti path folder dan nama file aslinya.";
            if (batches.length > 1) {
              summary.textContent +=
                " Upload besar akan dicicil otomatis menjadi " +
                batches.length +
                " batch, jadi tidak akan kepotong 20 halaman.";
            }
            fillOrderInput(orderInput, allFiles);

            clearBtn.classList.remove("d-none");
            list.classList.remove("d-none");
            list.innerHTML = allFiles
              .slice(0, 12)
              .map(function (file, index) {
                return (
                  '<span class="chapter-uploader-file">' +
                  '<span class="chapter-uploader-file-index">' +
                  String(index + 1).padStart(2, "0") +
                  "</span>" +
                  '<span class="chapter-uploader-file-name">' +
                  sourcePath(file) +
                  "</span>" +
                  '<span class="chapter-uploader-file-size">' +
                  formatSize(file.size || 0) +
                  "</span>" +
                  "</span>"
                );
              })
              .join("");

            if (allFiles.length > 12) {
              list.innerHTML +=
                '<span class="chapter-uploader-more">+' +
                (allFiles.length - 12) +
                " file lainnya</span>";
            }
          }

          if (pickFiles && inputFiles) {
            pickFiles.addEventListener("click", function () {
              inputFiles.click();
            });
            inputFiles.addEventListener("change", render);
          }

          if (pickFolder && inputFolder) {
            pickFolder.addEventListener("click", function () {
              inputFolder.click();
            });
            inputFolder.addEventListener("change", render);
          }

          if (clearBtn) {
            clearBtn.addEventListener("click", function () {
              if (inputFiles) inputFiles.value = "";
              if (inputFolder) inputFolder.value = "";
              render();
            });
          }

          var form = findParentForm(uploader);
          if (form) {
            form.addEventListener("submit", function (event) {
              var allFiles = getUploaderFiles(inputFiles, inputFolder);
              fillOrderInput(orderInput, allFiles);
              var batches = makeBatches(allFiles);
              if (allFiles.length > 0 && batches.length > 1) {
                event.preventDefault();
                uploadInBatches(form, uploader, allFiles, summary);
              }
            });
          }

          render();
        });
      })();
    </script>
  </body>
</html>


