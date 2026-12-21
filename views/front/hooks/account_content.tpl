<div class="bg-body p-4 p-md-5 rounded shadow-sm border">
    <ul class="nav nav-tabs mb-4" id="accountCartpayTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-bold" id="orders-tab" data-bs-toggle="tab" data-bs-target="#orders-pane" type="button" role="tab" aria-controls="orders-pane" aria-selected="true">
                <i class="bi bi-clock-history me-1"></i> Dernières commandes
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" id="products-tab" data-bs-toggle="tab" data-bs-target="#products-pane" type="button" role="tab" aria-controls="products-pane" aria-selected="false">
                <i class="bi bi-bag-check me-1"></i> Mes produits achetés
                {if !empty($purchased_products)}
                    <span class="badge bg-primary rounded-pill ms-1">{$purchased_products|@count}</span>
                {/if}
            </button>
        </li>
    </ul>

    <div class="tab-content" id="accountCartpayTabsContent">
        {* --- ONGLET 1 : DERNIÈRES COMMANDES --- *}
        <div class="tab-pane fade show active" id="orders-pane" role="tabpanel" aria-labelledby="orders-tab" tabindex="0">
            {if empty($recent_orders)}
                <p class="text-muted mb-0">Vous n'avez encore passé aucune commande.</p>
            {else}
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-3">
                        <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Référence</th>
                            <th>Total TTC</th>
                            <th>Statut</th>
                            <th class="text-end">Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        {foreach from=$recent_orders item=order}
                            <tr>
                                <td class="text-muted">{$order.date_add|date_format:"%d/%m/%Y"}</td>
                                <td class="fw-bold">{$order.reference|escape}</td>
                                <td class="fw-bold">{$order.total_ttc|number_format:2:',':' '} €</td>
                                <td>
                                    {if $order.status == 'paid'}<span class="badge bg-success">Payée</span>
                                    {elseif $order.status == 'pending'}<span class="badge bg-warning text-dark">En attente</span>
                                    {elseif $order.status == 'shipped'}<span class="badge bg-info text-dark">Expédiée</span>
                                    {elseif $order.status == 'failed'}<span class="badge bg-danger">Échouée</span>
                                    {else}<span class="badge bg-secondary">Annulée</span>{/if}
                                </td>
                                <td class="text-end">
                                    <a href="{$detail_url|escape}&id_order={$order.id_order}" class="btn btn-sm btn-outline-primary">
                                        Détails
                                    </a>
                                </td>
                            </tr>
                        {/foreach}
                        </tbody>
                    </table>
                </div>
                <div class="text-end">
                    <a href="{$history_url|escape}" class="btn btn-sm btn-link text-decoration-none">
                        Voir tout l'historique <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            {/if}
        </div>

        {* --- ONGLET 2 : PRODUITS ACHETÉS --- *}
        <div class="tab-pane fade" id="products-pane" role="tabpanel" aria-labelledby="products-tab" tabindex="0">
            {if empty($purchased_products)}
                <p class="text-muted mb-0">Aucun produit acheté pour le moment.</p>
            {else}
                <div class="row g-3">
                    {foreach from=$purchased_products item=prod}
                        <div class="col-12 col-md-6">
                            <div class="card h-100 border shadow-sm">
                                <div class="row g-0 h-100 align-items-center">
                                    <div class="col-4">
                                        <div class="ratio ratio-1x1 bg-light rounded-start overflow-hidden">
                                            {if !empty($prod.img)}
                                                <img src="{$prod.img|escape}" alt="{$prod.name|escape}" class="w-100 h-100 object-fit-cover" loading="lazy">
                                            {else}
                                                <div class="d-flex align-items-center justify-content-center text-muted">
                                                    <i class="bi bi-image fs-3"></i>
                                                </div>
                                            {/if}
                                        </div>
                                    </div>
                                    <div class="col-8">
                                        <div class="card-body py-2 px-3">
                                            <h3 class="h6 fw-bold mb-1 text-truncate" title="{$prod.name|escape}">
                                                {$prod.name|escape}
                                            </h3>
                                            <p class="small text-muted mb-2">
                                                Acheté le {$prod.purchase_date|date_format:"%d/%m/%Y"}
                                            </p>
                                            {if !empty($prod.url)}
                                                <a href="{$prod.url|escape}" class="btn btn-sm btn-primary">
                                                    <i class="bi bi-box-arrow-up-right me-1"></i> Accéder au produit
                                                </a>
                                            {else}
                                                <span class="badge bg-secondary">Produit indisponible</span>
                                            {/if}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    {/foreach}
                </div>
            {/if}
        </div>
    </div>
</div>
