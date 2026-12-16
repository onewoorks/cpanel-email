<?php
/**
 * @var Domain $domain
 * @var ?DomainUsage $usage
 * @var ?string $loadError
 * @var array $monthly
 * @var array $audit
 * @var array $daily
 * @var array<string,int> $activity
 * @var array<string,int> $actions
 * @var string $webmailUrl
 * @var string $passwordFormat
 * @var int $defaultQuota
 * @var int $minQuota
 */
$actionLabels = [
    'create'         => 'Cipta',
    'activate'       => 'Aktifkan',
    'deactivate'     => 'Nyahaktif',
    'reset_password' => 'Reset kata laluan',
    'change_quota'   => 'Tukar quota',
    'set_webmail'    => 'Webmail default',
    'set_max'        => 'Tukar had domain',
];
$level = static fn (float $p): string => $p >= 90 ? 'danger' : ($p >= 75 ? 'warn' : 'ok');
?>

<?php if ($loadError): ?>
    <div class="flash flash-error">Gagal memuatkan data dari cPanel: <?= e($loadError) ?></div>
<?php endif; ?>

<?php
// ---- Chart data -------------------------------------------------------------
$trendLabels = array_map(static fn ($r) => date('d/m', strtotime($r['snapshot_date'])), $daily);
$trendUsed = array_map(static fn ($r) => $r['used_bytes'] / 1048576, $daily);
$trendAlloc = array_map(static fn ($r) => (float) $r['allocated_mb'], $daily);
$trendMax = array_map(static fn ($r) => (float) $r['max_storage_mb'], $daily);
$trendAccounts = array_map(static fn ($r) => (float) $r['account_count'], $daily);
$activityTotal = array_sum($activity);
$greeting = (int) date('G') < 12 ? 'Selamat pagi' : ((int) date('G') < 19 ? 'Selamat petang' : 'Selamat malam');
// Shown to logged-in HR only as a hint; empty pattern = random password.
$sampleFormat = $passwordFormat === '' ? 'jana automatik' : strtr($passwordFormat, ['{year}' => date('Y'), '{symbol}' => '•', '{digits:5}' => '#####']);
?>

<section class="hero">
    <div>
        <div class="hero-kicker"><?= e($greeting) ?>, <?= e($user['name']) ?></div>
        <h1 class="hero-title"><?= e($domain->name) ?></h1>
        <div class="hero-sub">Ringkasan email domain · dikemaskini <?= e(date('d/m/Y H:i')) ?></div>
    </div>
    <div class="hero-actions">
        <a class="btn btn-light btn-sm" href="#cipta">+ Cipta email</a>
        <?php if ($webmailUrl !== ''): ?>
            <a class="btn btn-light btn-sm" href="<?= e($webmailUrl) ?>" target="_blank" rel="noopener">Buka Webmail</a>
        <?php endif; ?>
        <a class="btn btn-light btn-sm" href="?r=export">Muat turun CSV</a>
    </div>
</section>

<?php if ($usage): ?>
    <?php
    $max = $usage->maxMb();
    $allocPct = pct($usage->allocatedMb, $max);
    $usedPct = pct($usage->usedMb(), $max);
    $total = count($usage->accounts);
    $inactive = 0;
    $partial = 0;
    foreach ($usage->accounts as $a) {
        if ($a->isPartiallySuspended()) {
            $partial++;
        } elseif (!$a->isActive()) {
            $inactive++;
        }
    }
    $top = $usage->accounts;
    usort($top, static fn (MailAccount $a, MailAccount $b) => $b->usedBytes <=> $a->usedBytes);
    $top = array_slice($top, 0, 6);
    $topMax = $top ? max(1, $top[0]->usedBytes) : 1;
    $allocatedUnused = max(0, $usage->allocatedMb - $usage->usedMb());
    $free = max(0, $usage->unallocatedMb());
    $avgUsed = $total ? $usage->usedMb() / $total : 0;
    $nearFull = count(array_filter($usage->accounts, static fn (MailAccount $a) => $a->quotaMb && pct($a->usedMb(), $a->quotaMb) >= 90));
    ?>
    <section class="kpis">
        <div class="card kpi">
            <div class="kpi-label">Had storage domain</div>
            <div class="kpi-value"><?= e(fmt_mb($max)) ?></div>
            <div class="kpi-sub">pakej semasa</div>
        </div>
        <div class="card kpi">
            <div class="kpi-label">Diperuntukkan</div>
            <div class="kpi-value"><?= e(fmt_mb($usage->allocatedMb)) ?></div>
            <div class="bar bar-<?= $level($allocPct) ?>" data-pct="<?= $allocPct ?>"><span></span></div>
            <div class="kpi-sub"><?= $allocPct ?>% · baki <?= e(fmt_mb($free)) ?></div>
        </div>
        <div class="card kpi">
            <div class="kpi-label">Sebenar digunakan</div>
            <div class="kpi-value"><?= e(fmt_bytes($usage->usedBytes)) ?></div>
            <?= Charts::spark($trendUsed, 's-used') ?>
            <div class="kpi-sub"><?= $usedPct ?>% daripada had</div>
        </div>
        <div class="card kpi">
            <div class="kpi-label">Akaun email</div>
            <div class="kpi-value"><?= $total ?></div>
            <?= Charts::spark($trendAccounts, 's-accounts') ?>
            <div class="kpi-sub"><?= $usage->activeCount ?> aktif · <?= $total - $usage->activeCount ?> tidak aktif</div>
        </div>
        <div class="card kpi">
            <div class="kpi-label">Purata / akaun</div>
            <div class="kpi-value"><?= e(fmt_mb($avgUsed)) ?></div>
            <div class="kpi-sub">storage digunakan</div>
        </div>
        <div class="card kpi <?= $nearFull ? 'kpi-alert' : '' ?>">
            <div class="kpi-label">Hampir penuh (≥90%)</div>
            <div class="kpi-value"><?= $nearFull ?></div>
            <div class="kpi-sub"><?= $nearFull ? 'perlu naik quota' : 'semua akaun selesa' ?></div>
        </div>
    </section>

    <?php if ($usage->unlimitedCount > 0): ?>
        <div class="flash flash-warn">
            <?= $usage->unlimitedCount ?> akaun tiada had quota (unlimited) dan tidak dikira dalam "Diperuntukkan".
            Tetapkan quota untuk akaun tersebut supaya kiraan tepat.
        </div>
    <?php endif; ?>

    <div class="grid-3">
        <section class="card">
            <div class="card-head"><h2>Pecahan storage</h2></div>
            <div class="donut-wrap">
                <?= Charts::donut([
                    ['label' => 'Digunakan: ' . fmt_mb($usage->usedMb()), 'value' => $usage->usedMb(), 'class' => 'c-used'],
                    ['label' => 'Diperuntuk, belum guna: ' . fmt_mb($allocatedUnused), 'value' => $allocatedUnused, 'class' => 'c-alloc'],
                    ['label' => 'Belum diperuntuk: ' . fmt_mb($free), 'value' => $free, 'class' => 'c-free'],
                ], $usedPct . '%', 'digunakan') ?>
                <ul class="legend">
                    <li><i class="sw c-used"></i>Digunakan <b><?= e(fmt_mb($usage->usedMb())) ?></b></li>
                    <li><i class="sw c-alloc"></i>Quota belum guna <b><?= e(fmt_mb($allocatedUnused)) ?></b></li>
                    <li><i class="sw c-free"></i>Belum diperuntuk <b><?= e(fmt_mb($free)) ?></b></li>
                </ul>
            </div>
        </section>

        <section class="card span-2">
            <div class="card-head">
                <h2>Trend storage · 30 hari</h2>
                <ul class="legend legend-inline">
                    <li><i class="sw c-used"></i>Digunakan</li>
                    <li><i class="sw c-alloc"></i>Diperuntukkan</li>
                    <li><i class="sw c-max"></i>Had</li>
                </ul>
            </div>
            <?= Charts::trend($trendLabels, [
                ['label' => 'Had', 'values' => $trendMax, 'class' => 's-max', 'dashed' => true],
                ['label' => 'Diperuntukkan', 'values' => $trendAlloc, 'class' => 's-alloc'],
                ['label' => 'Digunakan', 'values' => $trendUsed, 'class' => 's-used', 'area' => true],
            ], static fn (float $v) => fmt_mb($v), 1024) ?>
        </section>
    </div>

    <div class="grid-3">
        <section class="card">
            <div class="card-head"><h2>Pengguna storage tertinggi</h2></div>
            <?php if (!$top): ?>
                <p class="muted">Belum ada akaun.</p>
            <?php else: ?>
                <ul class="toplist">
                    <?php foreach ($top as $a): ?>
                        <?php $qp = $a->quotaMb ? pct($a->usedMb(), $a->quotaMb) : 0; ?>
                        <li>
                            <div class="toplist-row">
                                <span class="toplist-name" title="<?= e($a->email) ?>"><?= e(strstr($a->email, '@', true)) ?></span>
                                <span class="muted small"><?= e(fmt_mb($a->usedMb())) ?><?= $a->quotaMb ? ' · ' . $qp . '%' : '' ?></span>
                            </div>
                            <div class="bar bar-sm bar-wide bar-<?= $level($qp) ?>" data-pct="<?= pct($a->usedBytes, $topMax) ?>"><span></span></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-head"><h2>Status akaun</h2></div>
            <div class="donut-wrap">
                <?= Charts::donut([
                    ['label' => "Aktif: {$usage->activeCount}", 'value' => $usage->activeCount, 'class' => 'c-ok'],
                    ['label' => "Tidak aktif: $inactive", 'value' => $inactive, 'class' => 'c-off'],
                    ['label' => "Separa: $partial", 'value' => $partial, 'class' => 'c-warn'],
                ], (string) $total, 'akaun', 140) ?>
                <ul class="legend">
                    <li><i class="sw c-ok"></i>Aktif <b><?= $usage->activeCount ?></b></li>
                    <li><i class="sw c-off"></i>Tidak aktif <b><?= $inactive ?></b></li>
                    <li><i class="sw c-warn"></i>Separa <b><?= $partial ?></b></li>
                </ul>
            </div>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Aktiviti · 14 hari</h2>
                <span class="pill"><?= $activityTotal ?></span>
            </div>
            <?php if ($activityTotal === 0): ?>
                <p class="muted chart-empty">Tiada tindakan dalam 14 hari lepas.</p>
            <?php else: ?>
                <?= Charts::columns($activity) ?>
            <?php endif; ?>
            <?php if ($actions): ?>
                <div class="chips">
                    <?php foreach ($actions as $act => $n): ?>
                        <span class="chip"><?= e($actionLabels[$act] ?? $act) ?> <b><?= (int) $n ?></b></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <section class="card" id="cipta">
        <div class="card-head">
            <h2>Cipta email baru</h2>
            <span class="muted small">Baki boleh diperuntuk: <b><?= e(fmt_mb($free)) ?></b></span>
        </div>
        <form method="post" action="?r=create" class="form-row">
            <?= Csrf::field() ?>
            <label class="grow">Nama email
                <span class="input-suffix">
                    <input name="local_part" required pattern="[a-zA-Z0-9._\-]+" placeholder="cth: ali.ahmad">
                    <span>@<?= e($domain->name) ?></span>
                </span>
            </label>
            <label>Kata laluan
                <input type="text" name="password" autocomplete="new-password" placeholder="Kosongkan = <?= e($sampleFormat) ?>">
            </label>
            <label class="narrow">Quota (MB)
                <input type="number" name="quota_mb" min="<?= $minQuota ?>" step="1" value="<?= $defaultQuota ?>" required>
            </label>
            <button class="btn btn-primary">Cipta</button>
        </form>
        <p class="muted small form-note">Email baru akan terus dibuka dengan <b>Roundcube</b> bila log masuk webmail.</p>
    </section>

    <section class="card">
        <div class="card-head">
            <h2>Senarai email <span class="pill"><?= $total ?></span></h2>
            <input type="search" class="table-filter" data-filter="#mail-table" placeholder="Cari email…" aria-label="Cari email">
        </div>
        <?php if (!$usage->accounts): ?>
            <p class="muted">Belum ada akaun email.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table id="mail-table">
                    <thead>
                    <tr><th>Email</th><th>Status</th><th>Storage</th><th class="right">Tindakan</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($usage->accounts as $a): ?>
                        <?php $p = $a->quotaMb ? pct($a->usedMb(), $a->quotaMb) : 0; ?>
                        <tr class="<?= $a->isActive() ? '' : 'row-inactive' ?>">
                            <td><?= e($a->email) ?></td>
                            <td>
                                <?php if ($a->isActive()): ?>
                                    <span class="badge badge-ok">Aktif</span>
                                <?php elseif ($a->isPartiallySuspended()): ?>
                                    <span class="badge badge-warn" title="Hanya sebahagian (log masuk / terima / hantar) digantung">Separa</span>
                                <?php else: ?>
                                    <span class="badge badge-off">Tidak aktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="storage-cell">
                                <?= e(fmt_mb($a->usedMb())) ?> / <?= $a->quotaMb ? e(fmt_mb($a->quotaMb)) : '∞' ?>
                                <?php if ($a->quotaMb): ?>
                                    <div class="bar bar-sm bar-<?= $level($p) ?>" data-pct="<?= $p ?>"><span></span></div>
                                <?php endif; ?>
                            </td>
                            <td class="right actions">
                                <?php $deactivate = !$a->isFullySuspended(); // active or partial -> suspend everything ?>
                                <form method="post" action="?r=toggle" class="inline"
                                      data-confirm="<?= $deactivate
                                          ? e("Nyahaktif {$a->email}? Pengguna tidak boleh log masuk, terima atau hantar email. Data mailbox tidak dipadam.")
                                          : e("Aktifkan semula {$a->email}?") ?>">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="email" value="<?= e($a->email) ?>">
                                    <input type="hidden" name="active" value="<?= $deactivate ? '0' : '1' ?>">
                                    <button class="btn btn-sm <?= $deactivate ? 'btn-danger-ghost' : 'btn-primary' ?>">
                                        <?= $a->isActive() ? 'Nyahaktif' : ($deactivate ? 'Nyahaktif penuh' : 'Aktifkan') ?>
                                    </button>
                                </form>
                                <details class="more">
                                    <summary class="btn btn-ghost btn-sm btn-icon" title="Lagi tindakan" aria-label="Lagi tindakan"><svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><circle cx="4" cy="10" r="1.8"/><circle cx="10" cy="10" r="1.8"/><circle cx="16" cy="10" r="1.8"/></svg></summary>
                                    <div class="more-panel">
                                        <form method="post" action="?r=password" class="stack-sm"
                                              data-confirm="<?= e("Tukar kata laluan {$a->email}?") ?>">
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="email" value="<?= e($a->email) ?>">
                                            <label>Kata laluan baru
                                                <input type="text" name="password" autocomplete="new-password" placeholder="Kosongkan = <?= e($sampleFormat) ?>">
                                            </label>
                                            <button class="btn btn-sm btn-warn">Reset kata laluan</button>
                                        </form>
                                        <form method="post" action="?r=quota" class="stack-sm">
                                            <?= Csrf::field() ?>
                                            <input type="hidden" name="email" value="<?= e($a->email) ?>">
                                            <label>Quota (MB)
                                                <input type="number" name="quota_mb" min="<?= $minQuota ?>" step="1"
                                                       value="<?= (int) ($a->quotaMb ?? $defaultQuota) ?>" required>
                                            </label>
                                            <button class="btn btn-sm btn-primary">Simpan quota</button>
                                        </form>
                                    </div>
                                </details>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<div class="two-col">
    <section class="card">
        <div class="card-head">
            <h2>Penggunaan bulanan</h2>
            <a class="btn btn-ghost btn-sm" href="?r=export">CSV</a>
        </div>
        <?php if (!$monthly): ?>
            <p class="muted">Belum ada rekod. Data direkod setiap hari oleh cron.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>Bulan</th><th>Puncak guna</th><th>Puncak quota</th><th>Had</th><th>Akaun</th></tr></thead>
                <tbody>
                <?php foreach ($monthly as $m): ?>
                    <tr>
                        <td><?= e($m['month']) ?></td>
                        <td><?= e(fmt_bytes((int) $m['peak_used_bytes'])) ?></td>
                        <td><?= e(fmt_mb((int) $m['peak_allocated_mb'])) ?></td>
                        <td><?= e(fmt_mb((int) $m['max_storage_mb'])) ?></td>
                        <td><?= (int) $m['peak_accounts'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Aktiviti terkini</h2>
        <?php if (!$audit): ?>
            <p class="muted">Tiada aktiviti lagi.</p>
        <?php else: ?>
            <ul class="audit">
                <?php foreach ($audit as $row): ?>
                    <li>
                        <span class="muted"><?= e(fmt_time($row['created_at'])) ?></span>
                        <strong><?= e($actionLabels[$row['action']] ?? $row['action']) ?></strong>
                        <?= e($row['target']) ?>
                        <?php if ($row['detail']): ?><span class="muted">(<?= e($row['detail']) ?>)</span><?php endif; ?>
                        <div class="muted small">oleh <?= e($row['actor']) ?></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
