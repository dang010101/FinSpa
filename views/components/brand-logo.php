<?php extract(['inverse' => false, 'tagline' => true], EXTR_SKIP); ?>
<span <?= $attributes->class(['finspa-brand']) ?>>
    <img class="finspa-logo" src="<?= e(asset('images/brand/finspa-'.($inverse ? 'logo-light' : 'logo').'.svg')) ?>" alt="FinSpa" width="195" height="60">
    <?php if($tagline): ?><small class="finspa-tagline">Chăm sóc an nhiên</small><?php endif; ?>
</span>
