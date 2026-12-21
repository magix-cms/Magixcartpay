{extends file="layout.tpl"}

{block name='head:title'}Mes produits achetés{/block}

{block name='article'}
    <div class="container py-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="h2 fw-bold mb-0"><i class="bi bi-bag-check text-primary me-2"></i> Mes produits achetés</h1>
            <a href="{$site_url|trim:'/'}/{$current_lang.iso_lang|lower}/magixaccount/profile" class="btn btn-outline-secondary">
                <i class="bi bi-person me-1"></i> Mon profil
            </a>
        </div>

        {if empty($purchased_products)}
            <div class="alert alert-light text-center p-5 shadow-sm border">
                <i class="bi bi-bag fs-1 text-muted d-block mb-3"></i>
                <h5 class="fw-bold">Vous n'avez encore aucun produit acheté.</h5>
                <a href="{$site_url|trim:'/'}/{$current_lang.iso_lang|lower}/catalog/" class="btn btn-primary mt-3">Découvrir la boutique</a>
            </div>
        {else}
            <div class="row g-4">
                {foreach from=$purchased_products item=prod}
                    <div class="col-12 col-sm-6 col-lg-4">
                        <div class="card h-100 shadow-sm border-0">
                            <div class="ratio ratio-4x3 bg-light overflow-hidden rounded-top">
                                {if !empty($prod.img)}
                                    <img src="{$prod.img|escape}" alt="{$prod.name|escape}" class="w-100 h-100 object-fit-cover" loading="lazy">
                                {else}
                                    <div class="d-flex align-items-center justify-content-center text-muted">
                                        <i class="bi bi-image fs-1"></i>
                                    </div>
                                {/if}
                            </div>
                            <div class="card-body d-flex flex-column">
                                <h2 class="h5 fw-bold mb-1">{$prod.name|escape}</h2>
                                <p class="small text-muted mb-3">
                                    Commande {$prod.order_reference|escape} — {$prod.purchase_date|date_format:"%d/%m/%Y"}
                                </p>
                                <div class="mt-auto">
                                    {if !empty($prod.url)}
                                        <a href="{$prod.url|escape}" class="btn btn-primary w-100">
                                            <i class="bi bi-unlock me-1"></i> Accéder au contenu
                                        </a>
                                    {else}
                                        <span class="btn btn-outline-secondary disabled w-100">Fiche indisponible</span>
                                    {/if}
                                </div>
                            </div>
                        </div>
                    </div>
                {/foreach}
            </div>
        {/if}
    </div>
{/block}
