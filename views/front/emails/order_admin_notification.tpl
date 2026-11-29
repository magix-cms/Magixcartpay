{extends file="emails/layout.tpl"}

{block name="email_content"}
    <table width="100%" border="0" cellspacing="0" cellpadding="0">
        <tr>
            <td style="padding: 20px; font-family: sans-serif; font-size: 16px; line-height: 24px; color: #333333;">
                <h2 style="margin-top: 0; color: #d32f2f;">
                    {#cartpay_admin_mail_title#}
                </h2>

                <p>
                    {#cartpay_admin_mail_intro#}<br>
                    <strong>{#cartpay_type_label#} :</strong> {if $type_doc == 'order'}{#cartpay_type_order#}{else}{#cartpay_type_quotation#}{/if}<br>
                    <strong>{#cartpay_reference_label#} :</strong> {$reference}
                </p>

                <hr style="border:none; border-top: 1px solid #EEEEEE; margin: 20px 0;">

                <table width="100%" border="0" cellspacing="0" cellpadding="0" style="margin-bottom: 25px;">
                    <tr>
                        <td width="48%" valign="top">
                            <!-- COORDONNÉES CLIENT / FACTURATION -->
                            <h3 style="color: #444444; font-size: 18px;">{#cartpay_billing#}</h3>
                            <div style="background: #f8f9fa; border-left: 4px solid #d32f2f; padding: 15px; font-size: 15px; line-height: 22px;">
                                {if !empty($address.company)}<strong>{$address.company}</strong><br>{/if}
                                {if !empty($address.vat_number)}{#cartpay_vat#} : {$address.vat_number}<br><br>{/if}
                                {$address.firstname} {$address.lastname}<br>
                                {$address.street}<br>
                                {$address.postcode} {$address.city}<br>
                                {$address.country}<br><br>
                                <strong>{#cartpay_phone_label#} :</strong> {$address.phone|default:$smarty.config.cartpay_not_provided}<br>
                                <strong>{#cartpay_email_label#} :</strong> <a href="mailto:{$address.email}" style="color: #d32f2f; text-decoration: none;">{$address.email}</a>
                            </div>
                        </td>
                        <td width="4%"></td>
                        <td width="48%" valign="top">
                            <!-- ADRESSE DE LIVRAISON (Conditionnelle) -->
                            {if !empty($shippingAddress)}
                                <h3 style="color: #444444; font-size: 18px;">{#cartpay_shipping#}</h3>
                                <div style="background: #f8f9fa; border-left: 4px solid #198754; padding: 15px; font-size: 15px; line-height: 22px;">
                                    {if !empty($shippingAddress.company)}<strong>{$shippingAddress.company}</strong><br>{/if}
                                    {$shippingAddress.firstname} {$shippingAddress.lastname}<br>
                                    {$shippingAddress.street}<br>
                                    {$shippingAddress.postcode} {$shippingAddress.city}<br>
                                    {$shippingAddress.country}<br><br>
                                    <strong>{#cartpay_phone_label#} :</strong> {$shippingAddress.phone|default:$smarty.config.cartpay_not_provided}<br>
                                </div>
                            {/if}
                        </td>
                    </tr>
                </table>

                <!-- DÉTAIL DES ARTICLES -->
                <h3 style="color: #444444; font-size: 18px; margin-top: 25px;">{#cartpay_admin_cart_content#}</h3>
                <table width="100%" cellpadding="10" cellspacing="0" style="border: 1px solid #dddddd; border-collapse: collapse; margin-bottom: 20px; font-size: 14px;">
                    <thead>
                    <tr style="background-color: #f8f9fa;">
                        <th style="border: 1px solid #dddddd; text-align: left;">{#cartpay_col_item#}</th>
                        <th style="border: 1px solid #dddddd; text-align: center;">{#cartpay_col_qty#}</th>
                        <th style="border: 1px solid #dddddd; text-align: right;">{#cartpay_col_total_ht#}</th>
                    </tr>
                    </thead>
                    <tbody>
                    {foreach from=$cart.items item=item}
                        <tr>
                            <td style="border: 1px solid #dddddd;">
                                <strong>{$item.name}</strong><br>
                                <span style="color: #777777; font-size: 12px;">{#cartpay_ref_label#}: {$item.reference|default:$smarty.config.cartpay_na}</span>
                            </td>
                            <td style="border: 1px solid #dddddd; text-align: center;">{$item.quantity}</td>
                            <td style="border: 1px solid #dddddd; text-align: right;">{$item.total_price|number_format:2:',':' '} €</td>
                        </tr>
                    {/foreach}
                    </tbody>
                    <tfoot>
                    <tr>
                        <td colspan="2" style="border: 1px solid #dddddd; text-align: right; padding-top: 15px;"><strong>{#cartpay_total_ht#} :</strong></td>
                        <td style="border: 1px solid #dddddd; text-align: right; padding-top: 15px;">{$cart.summary.total_ht|number_format:2:',':' '} €</td>
                    </tr>
                    {if $type_doc == 'order'}
                        <tr>
                            <td colspan="2" style="border: 1px solid #dddddd; text-align: right;"><strong>{#cartpay_shipping_ht#} :</strong></td>
                            <td style="border: 1px solid #dddddd; text-align: right;">{$cart.summary.total_shipping_ht|default:'0.00'|number_format:2:',':' '} €</td>
                        </tr>
                    {/if}
                    <tr>
                        <td colspan="2" style="border: 1px solid #dddddd; text-align: right;"><strong>{#cartpay_vat#} ({$cart.summary.tax_rate|number_format:2:',':' '}%) :</strong></td>
                        <td style="border: 1px solid #dddddd; text-align: right;">{$cart.summary.total_tax|number_format:2:',':' '} €</td>
                    </tr>
                    <tr style="background-color: #f8f9fa;">
                        <td colspan="2" style="border: 1px solid #dddddd; text-align: right; font-size: 16px;"><strong>{#cartpay_total_ttc#} :</strong></td>
                        <td style="border: 1px solid #dddddd; text-align: right; color: #d32f2f; font-weight: bold; font-size: 16px;">{$cart.summary.total_ttc|number_format:2:',':' '} €</td>
                    </tr>
                    </tfoot>
                </table>

                <p style="margin-top: 25px; text-align: center;">
                    <a href="{$site_url|trim:'/'}/magixadmin/index.php?controller=Magixcartpay" style="display: inline-block; padding: 10px 20px; background-color: #333; color: #fff; text-decoration: none; border-radius: 4px;">{#cartpay_admin_view_order#}</a>
                </p>
            </td>
        </tr>
    </table>
{/block}