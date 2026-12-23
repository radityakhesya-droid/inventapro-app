<?php
function renderStatCard(array $card): void {
    $title      = htmlspecialchars($card['title'] ?? '', ENT_QUOTES, 'UTF-8');
    $value      = htmlspecialchars((string)($card['value'] ?? '0'), ENT_QUOTES, 'UTF-8');
    $unit       = htmlspecialchars($card['unit'] ?? '', ENT_QUOTES, 'UTF-8');
    $icon       = htmlspecialchars($card['icon'] ?? 'box', ENT_QUOTES, 'UTF-8');
    $accent     = htmlspecialchars($card['accent'] ?? 'blue', ENT_QUOTES, 'UTF-8');
    $change     = htmlspecialchars($card['change'] ?? '+0%', ENT_QUOTES, 'UTF-8');
    $trend      = ($card['trend'] ?? 'up') === 'down' ? 'down' : 'up';
    $comparison = htmlspecialchars($card['comparison'] ?? 'dari bulan lalu', ENT_QUOTES, 'UTF-8');
    $trendIcon  = $trend === 'up' ? 'trending-up' : 'trending-down';
    ?>
    <article class="stat-card card-hover" data-skeleton-ready>
        <div class="stat-card-top">
            <div class="stat-icon accent-<?= $accent ?>">
                <i data-lucide="<?= $icon ?>"></i>
            </div>
            <?php if ($change !== ''): ?>
            <span class="trend-badge trend-<?= $trend ?>">
                <i data-lucide="<?= $trendIcon ?>"></i>
                <?= $change ?>
            </span>
            <?php endif; ?>
        </div>
        <div class="stat-card-body">
            <div class="stat-value">
                <?= $value ?>
                <?php if ($unit !== ''): ?>
                    <span class="stat-unit"><?= $unit ?></span>
                <?php endif; ?>
            </div>
            <p class="stat-label"><?= $title ?></p>
        </div>
        <div class="stat-card-footer">
            <span><?= $comparison ?></span>
        </div>
    </article>
    <?php
}