{extends file="layout.tpl"}

{block name='head:title'}{#cartpay_my_orders#}{/block}

{block name='article'}
    <div class="container py-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="h2 fw-bold mb-0"><i class="bi bi-clock-history text-primary me-2"></i> {#cartpay_my_orders#}</h1>
            <a href="{$site_url|trim:'/'}/{$current_lang.iso_lang|lower}/magixaccount" class="btn btn-outline-secondary">
                <i class="bi bi-person me-1"></i> {#cartpay_my_account#}
            </a>
        </div>

        {if empty($orders)}
            <div class="alert alert-light text-center p-5 shadow-sm border">
                <i class="bi bi-receipt fs-1 text-muted d-block mb-3"></i>
                <h5 class="fw-bold">{#cartpay_no_orders#}</h5>
                <a href="{$site_url|trim:'/'}/{$current_lang.iso_lang|lower}/catalog/" class="btn btn-primary mt-3">{#cartpay_go_to_shop#}</a>
            </div>
        {else}
            <div class="card shadow-sm border-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th class="px-4 py-3">{#cartpay_col_date#}</th>
                            <th>{#cartpay_col_reference#}</th>
                            <th>{#cartpay_col_type#}</th>
                            <th>{#cartpay_col_total_ttc#}</th>
                            <th>{#cartpay_col_status#}</th>
                            <th class="text-end px-4">{#cartpay_col_action#}</th>
                        </tr>
                        </thead>
                        <tbody>
                        {foreach from=$orders item=order}
                            <tr>
                                <td class="px-4 text-muted">{$order.date_add|date_format:"%d/%m/%Y"}</td>
                                <td class="fw-bold text-dark">{$order.reference}</td>
                                <td>
                                    {if $order.type_doc == 'order'}{#cartpay_order#}{else}{#cartpay_quotation#}{/if}
                                </td>
                                <td class="fw-bold">{$order.total_ttc|number_format:2:',':' '} €</td>
                                <td>
                                    {if $order.status == 'pending'}<span class="badge bg-warning text-dark">{#cartpay_status_pending#}</span>{/if}
                                    {if $order.status == 'paid'}<span class="badge bg-success">{#cartpay_status_paid#}</span>{/if}
                                    {if $order.status == 'failed'}<span class="badge bg-danger">{#cartpay_status_failed#}</span>{/if}
                                    {if $order.status == 'shipped'}<span class="badge bg-info text-dark">{#cartpay_status_shipped#}</span>{/if}
                                    {if $order.status == 'canceled'}<span class="badge bg-secondary">{#cartpay_status_canceled#}</span>{/if}
                                </td>
                                <td class="text-end px-4">
                                    <a href="{$site_url|trim:'/'}/{$current_lang.iso_lang|lower}/?controller=Magixcartpay&action=order_detail&id_order={$order.id_order}" class="btn btn-sm btn-outline-primary">
                                        {#cartpay_details#} <i class="bi bi-chevron-right ms-1"></i>
                                    </a>
                                </td>
                            </tr>
                        {/foreach}
                        </tbody>
                    </table>
                </div>
            </div>
        {/if}
    </div>
{/block}