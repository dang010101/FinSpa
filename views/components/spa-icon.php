<?php extract(['name' => 'leaf'], EXTR_SKIP); ?>
<svg <?= $attributes->class(['spa-icon']) ?> width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
<?php switch($name): case 'arrow': ?> <path d="M4 12h16m-6-6 6 6-6 6"/> <?php break; ?>
<?php case 'clock': ?> <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/> <?php break; ?>
<?php case 'calendar': ?> <rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 11h18m-13 5h3"/> <?php break; ?>
<?php case 'check': ?> <path d="m5 12 4 4L19 6"/> <?php break; ?>
<?php default: ?> <path d="M12 20C3 19 1 11 4 7c4 0 7 3 8 7 1-4 4-7 8-7 3 4 1 12-8 13Z"/><path d="M12 14C8 10 9 5 12 2c3 3 4 8 0 12Z"/>
<?php endswitch; ?>
</svg>
