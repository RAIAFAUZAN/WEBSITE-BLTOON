<?php
require_once __DIR__ . '/_groups_common.php';

bltoon_groups_ensure_tables($mysqli);
$user = bltoon_groups_current_user($mysqli);

$role = (string)($user['role'] ?? 'user');
$dashboard = bltoon_groups_dashboard_link($role);
$avatarSrc = bltoon_groups_media_src($user['avatar_url'] ?? '');
$initials = bltoon_groups_user_initials((string)($user['user_name'] ?? 'User'));

$errors = [];
$groupName = trim((string)($_POST['group_name'] ?? ''));
$groupDescription = trim((string)($_POST['group_description'] ?? ''));
$contactTypes = is_array($_POST['contact_type'] ?? null) ? $_POST['contact_type'] : ['discord'];
$contactLabels = is_array($_POST['contact_label'] ?? null) ? $_POST['contact_label'] : [''];
$contactValues = is_array($_POST['contact_value'] ?? null) ? $_POST['contact_value'] : [''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contacts = bltoon_group_normalize_contacts($contactTypes, $contactLabels, $contactValues);

    if (mb_strlen($groupName) < 3) {
        $errors[] = 'Nama group minimal 3 karakter.';
    }
    if (mb_strlen($groupName) > 120) {
        $errors[] = 'Nama group maksimal 120 karakter.';
    }
    if ($groupDescription !== '' && mb_strlen($groupDescription) > 4000) {
        $errors[] = 'Deskripsi group maksimal 4000 karakter.';
    }
    if (count($contacts) > 8) {
        $errors[] = 'Maksimal 8 kontak group agar tampilannya tetap rapi.';
    }

    foreach ($contacts as $contact) {
        if (trim((string)$contact['contact_value']) === '') {
            $errors[] = 'Semua kontak group yang ditambahkan harus punya nilai kontak.';
            break;
        }
    }

    if (empty($errors)) {
        $groupName = mb_substr($groupName, 0, 120);
        $groupDescription = mb_substr($groupDescription, 0, 4000);
        $slug = bltoon_group_unique_slug($mysqli, $groupName);
        $now = date('Y-m-d H:i:s');

        $mysqli->begin_transaction();

        try {
            $stmtGroup = $mysqli->prepare(
                'INSERT INTO community_groups (owner_user_id, group_name, slug, description, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $ownerId = (int)($user['id'] ?? 0);
            $stmtGroup->bind_param('isssss', $ownerId, $groupName, $slug, $groupDescription, $now, $now);
            $stmtGroup->execute();

            $groupId = (int)$mysqli->insert_id;

            $stmtMember = $mysqli->prepare(
                'INSERT INTO community_group_members (group_id, user_id, member_role, created_at)
                 VALUES (?, ?, "owner", ?)'
            );
            $stmtMember->bind_param('iis', $groupId, $ownerId, $now);
            $stmtMember->execute();

            bltoon_group_insert_contacts($mysqli, $groupId, $contacts, $now);
            $mysqli->commit();

            header(
                'Location: groups.php?tab=my&msg_type=success&msg=' .
                rawurlencode('Group berhasil dibuat. Sekarang group kamu sudah muncul di My Groups.')
            );
            exit;
        } catch (Throwable $e) {
            $mysqli->rollback();
            $errors[] = 'Gagal menyimpan group. Silakan coba lagi.';
        }
    }
}
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Create Group - BLToon</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="../style.css?v=20260406-groups-1" />
    <script src="../scripts/ui_motion.js?v=20260511-backfix-1" defer></script>
  </head>
  <body>
    <div class="k-app community-page group-create-page">
      <div class="community-shell">
        <aside class="community-sidebar">
          <a class="community-brand" href="../home.html">BLToon</a>

          <div class="community-user-card">
            <?php if ($avatarSrc): ?>
              <img class="community-user-avatar" src="<?php echo htmlspecialchars($avatarSrc); ?>" alt="Avatar" />
            <?php else: ?>
              <div class="community-user-avatar community-user-avatar-fallback"><?php echo htmlspecialchars($initials); ?></div>
            <?php endif; ?>
            <div>
              <strong><?php echo htmlspecialchars((string)($user['user_name'] ?? 'User')); ?></strong>
              <span><?php echo htmlspecialchars(ucfirst($role)); ?></span>
            </div>
          </div>

          <nav class="community-menu">
            <a href="../home.html">Original</a>
            <a href="profile.php">My Profile</a>
            <a class="active" href="groups.php?tab=my">My Groups</a>
            <?php if ($dashboard['href'] !== ''): ?>
              <a href="<?php echo htmlspecialchars($dashboard['href']); ?>"><?php echo htmlspecialchars($dashboard['label']); ?></a>
            <?php endif; ?>
          </nav>
        </aside>

        <main class="community-main">
          <header class="community-topbar">
            <div>
              <a class="community-back-link" href="groups.php?tab=my">Kembali ke Groups</a>
              <h1>Create Group</h1>
            </div>
            <div class="community-top-actions">
              <a class="btn btn-outline-light btn-sm" href="groups.php?tab=my">Cancel</a>
            </div>
          </header>

          <?php if (!empty($errors)): ?>
            <div class="alert alert-danger community-alert">
              <?php echo htmlspecialchars($errors[0]); ?>
            </div>
          <?php endif; ?>

          <form method="post" class="group-create-form" data-group-create-form>
            <div class="group-create-layout">
              <aside class="group-create-nav">
                <button type="button" class="group-create-nav-link is-active" data-group-section-trigger="all">View all</button>
                <button type="button" class="group-create-nav-link" data-group-section-trigger="info">Info</button>
                <button type="button" class="group-create-nav-link" data-group-section-trigger="details">Details</button>
              </aside>

              <div class="group-create-content">
                <section class="group-section-panel" data-group-section="info">
                  <div class="group-section-head">
                    <span class="group-section-kicker">Info</span>
                    <h2>Identitas utama group kamu</h2>
                    <p>Isi nama dan deskripsi singkat agar orang lain mudah mengenali tim atau komunitasmu.</p>
                  </div>

                  <div class="group-field">
                    <label class="form-label">Group Name</label>
                    <input
                      type="text"
                      name="group_name"
                      class="form-control"
                      maxlength="120"
                      required
                      value="<?php echo htmlspecialchars($groupName); ?>"
                      placeholder="Contoh: Ministry vs Resistance"
                    />
                  </div>

                  <div class="group-field">
                    <label class="form-label">Group Description</label>
                    <textarea
                      name="group_description"
                      class="form-control group-description-field"
                      rows="5"
                      maxlength="4000"
                      placeholder="Jelaskan fokus group kamu, misalnya tim author, circle editor, komunitas pembaca, atau tempat koordinasi rilisan."
                    ><?php echo htmlspecialchars($groupDescription); ?></textarea>
                  </div>
                </section>

                <section class="group-section-panel" data-group-section="details">
                  <div class="group-section-head">
                    <span class="group-section-kicker">Details</span>
                    <h2>Kontak group</h2>
                    <p>Tambahkan jalur kontak yang ingin dipakai anggota atau pengunjung group untuk menghubungi tim kamu.</p>
                  </div>

                  <div class="group-contact-list" data-group-contact-list>
                    <?php
                    $seedCount = max(count($contactTypes), count($contactLabels), count($contactValues));
                    if ($seedCount < 1) {
                        $seedCount = 1;
                    }
                    for ($i = 0; $i < $seedCount; $i++):
                        $contactTypeValue = trim((string)($contactTypes[$i] ?? 'discord'));
                        $contactLabelValue = trim((string)($contactLabels[$i] ?? ''));
                        $contactRawValue = trim((string)($contactValues[$i] ?? ''));
                    ?>
                      <div class="group-contact-row" data-group-contact-row>
                        <div class="group-contact-grid">
                          <div>
                            <label class="form-label">Tipe Kontak</label>
                            <select name="contact_type[]" class="form-select">
                              <?php
                              $contactOptions = [
                                  'discord' => 'Discord',
                                  'email' => 'Email',
                                  'website' => 'Website',
                                  'instagram' => 'Instagram',
                                  'facebook' => 'Facebook',
                                  'twitter' => 'Twitter / X',
                                  'whatsapp' => 'WhatsApp',
                                  'other' => 'Other',
                              ];
                              foreach ($contactOptions as $value => $label):
                              ?>
                                <option value="<?php echo htmlspecialchars($value); ?>" <?php echo $contactTypeValue === $value ? 'selected' : ''; ?>>
                                  <?php echo htmlspecialchars($label); ?>
                                </option>
                              <?php endforeach; ?>
                            </select>
                          </div>
                          <div>
                            <label class="form-label">Label Kontak</label>
                            <input
                              type="text"
                              name="contact_label[]"
                              class="form-control"
                              maxlength="80"
                              value="<?php echo htmlspecialchars($contactLabelValue); ?>"
                              placeholder="Contoh: Admin Discord"
                            />
                          </div>
                          <div>
                            <label class="form-label">Nilai Kontak</label>
                            <input
                              type="text"
                              name="contact_value[]"
                              class="form-control"
                              maxlength="255"
                              value="<?php echo htmlspecialchars($contactRawValue); ?>"
                              placeholder="Contoh: discord.gg/bltoon"
                            />
                          </div>
                        </div>
                        <button type="button" class="group-contact-remove" data-remove-contact>Hapus</button>
                      </div>
                    <?php endfor; ?>
                  </div>

                  <button type="button" class="community-outline-create group-add-contact-btn" data-add-group-contact>
                    <span>+</span>
                    <strong>Add Group Contact</strong>
                  </button>
                </section>
              </div>
            </div>

            <div class="group-create-footer">
              <a class="btn btn-outline-light group-cancel-btn" href="groups.php?tab=my">Cancel</a>
              <button class="btn btn-accent group-save-btn" type="submit">Save</button>
            </div>
          </form>
        </main>
      </div>
    </div>

    <template id="groupContactTemplate">
      <div class="group-contact-row" data-group-contact-row>
        <div class="group-contact-grid">
          <div>
            <label class="form-label">Tipe Kontak</label>
            <select name="contact_type[]" class="form-select">
              <option value="discord">Discord</option>
              <option value="email">Email</option>
              <option value="website">Website</option>
              <option value="instagram">Instagram</option>
              <option value="facebook">Facebook</option>
              <option value="twitter">Twitter / X</option>
              <option value="whatsapp">WhatsApp</option>
              <option value="other">Other</option>
            </select>
          </div>
          <div>
            <label class="form-label">Label Kontak</label>
            <input type="text" name="contact_label[]" class="form-control" maxlength="80" placeholder="Contoh: Admin Discord" />
          </div>
          <div>
            <label class="form-label">Nilai Kontak</label>
            <input type="text" name="contact_value[]" class="form-control" maxlength="255" placeholder="Contoh: discord.gg/bltoon" />
          </div>
        </div>
        <button type="button" class="group-contact-remove" data-remove-contact>Hapus</button>
      </div>
    </template>

    <script>
      (function () {
        var form = document.querySelector('[data-group-create-form]');
        if (!form) {
          return;
        }

        var sectionButtons = Array.prototype.slice.call(
          document.querySelectorAll('[data-group-section-trigger]')
        );
        var sections = Array.prototype.slice.call(
          document.querySelectorAll('[data-group-section]')
        );
        var contactList = document.querySelector('[data-group-contact-list]');
        var contactTemplate = document.getElementById('groupContactTemplate');
        var addContactButton = document.querySelector('[data-add-group-contact]');

        function applySection(mode) {
          sectionButtons.forEach(function (button) {
            button.classList.toggle(
              'is-active',
              button.getAttribute('data-group-section-trigger') === mode
            );
          });

          sections.forEach(function (section) {
            var key = section.getAttribute('data-group-section');
            var visible = mode === 'all' || key === mode;
            section.classList.toggle('is-hidden', !visible);
          });
        }

        sectionButtons.forEach(function (button) {
          button.addEventListener('click', function () {
            var mode = button.getAttribute('data-group-section-trigger') || 'all';
            applySection(mode);
          });
        });

        function syncRemoveButtons() {
          var rows = contactList ? contactList.querySelectorAll('[data-group-contact-row]') : [];
          Array.prototype.forEach.call(rows, function (row) {
            var removeButton = row.querySelector('[data-remove-contact]');
            if (!removeButton) {
              return;
            }
            removeButton.disabled = rows.length <= 1;
          });
        }

        if (contactList) {
          contactList.addEventListener('click', function (event) {
            var removeButton = event.target.closest('[data-remove-contact]');
            if (!removeButton) {
              return;
            }
            var row = removeButton.closest('[data-group-contact-row]');
            if (!row) {
              return;
            }
            row.remove();
            syncRemoveButtons();
          });
        }

        if (addContactButton && contactTemplate && contactList) {
          addContactButton.addEventListener('click', function () {
            var clone = document.importNode(contactTemplate.content, true);
            contactList.appendChild(clone);
            syncRemoveButtons();
          });
        }

        applySection('all');
        syncRemoveButtons();
      })();
    </script>
  </body>
</html>
