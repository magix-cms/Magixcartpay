{extends file="layout.tpl"}

{block name='head:title'}{#cartpay_success_title#}{/block}

{block name='article'}
    <div class="container py-5 text-center">
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="card shadow border-0 p-5">
                    <div class="mb-4">
                        <i class="bi bi-check-circle-fill text-success" style="font-size: 4rem;"></i>
                    </div>
                    <h1 class="h2 fw-bold text-dark mb-3">{#cartpay_thank_you#}</h1>
                    <p class="lead text-muted mb-4">
                        {#cartpay_success_msg_before#} <strong class="text-primary">{$smarty.get.success|escape}</strong> {#cartpay_success_msg_after#}
                    </p>
                    <div class="d-grid gap-2 d-md-block">
                        <a href="{$site_url|trim:'/'}/{$current_lang.iso_lang|lower}/" class="btn btn-outline-secondary px-4 fw-bold">
                            {#cartpay_back_home#}
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
{/block}