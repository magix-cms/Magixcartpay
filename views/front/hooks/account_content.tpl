<div class="bg-body p-4 p-md-5 rounded shadow-sm border mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4 border-bottom pb-2">
        <h2 class="h4 mb-0 fw-bold">{#cartpay_recent_orders#}</h2>
        {if !empty($recent_orders)}
            <a href="{$history_url}" class="btn btn-sm btn-outline-primary">{#cartpay_view_all#}</a>
        {/if}
    </div>

    {if empty($recent_orders)}
        <div class="text-center p-4">
            <i class="bi bi-receipt fs-2 text-muted mb-2 d-block"></i>
            <p class="text-muted mb-0">{#cartpay_no_orders_yet#}</p>
        </div>
    {else}
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 text-nowrap">
                <thead class="table-light">
                <tr>
                    <th>{#cartpay_col_date#}</th>
                    <th>{#cartpay_col_reference#}</th>
                    <th>{#cartpay_col_status#}</th>
                    <th class="text-end">{#cartpay_col_total_ttc#}</th>
                    <th class="text-end"></th>
                </tr>
                </thead>
                <tbody>
                {foreach from=$recent_orders item=order}
                    <tr>
                        <td class="text-muted small">{$order.date_add|date_format:"%d/%m/%Y"}</td>
                        <td class="fw-bold">{$order.reference}</td>
                        <td>
                            {if $order.status == 'pending'}<span class="badge bg-warning text-dark">{#cartpay_status_pending#}</span>{/if}
                            {if $order.status == 'paid'}<span class="badge bg-success">{#cartpay_status_paid#}</span>{/if}
                            {if $order.status == 'failed'}<span class="badge bg-danger">{#cartpay_status_failed#}</span>{/if}
                            {if $order.status == 'shipped'}<span class="badge bg-info text-dark">{#cartpay_status_shipped#}</span>{/if}
                            {if $order.status == 'canceled'}<span class="badge bg-secondary">{#cartpay_status_canceled#}</span>{/if}
                        </td>
                        <td class="text-end fw-bold">{$order.total_ttc|number_format:2:',':' '} €</td>
                        <td class="text-end">
                            <a href="{$detail_url}&id_order={$order.id_order}" class="btn btn-sm btn-light border" title="{#cartpay_order_details#}">
                                <i class="bi bi-eye"></i>
                            </a>
                        </td>
                    </tr>
                {/foreach}
                </tbody>
            </table>
        </div>
    {/if}
</div>