{extends file="emails/layout.tpl"}

{block name="email_content"}
    <table width="100%" border="0" cellspacing="0" cellpadding="0">
        <tr>
            <td style="padding: 20px; font-family: sans-serif; font-size: 16px; line-height: 24px; color: #333333;">
                <h2 style="margin-top: 0; color: {$main_color|default:'#0d6efd'};">
                    {#cartpay_mail_hello#} {$address.firstname|escape} {$address.lastname|escape},
                </h2>

                <p>
                    {if $type_doc == 'order'}
                        {#cartpay_mail_order_thanks#}
                    {else}
                        {#cartpay_mail_quotation_thanks#}
                    {/if}
                    {#cartpay_mail_summary_intro#} <strong>{$reference}</strong> :
                </p>

                <hr style="border:none; border-top: 1px solid #EEEEEE; margin: 20px 0;">

                <!-- DÉTAIL DES ARTICLES -->
                <h3 style="color: #444444; font-size: 18px;">{#cartpay_mail_cart_details#}</h3>
                <table width="100%" cellpadding="10" cellspacing="0" style="border: 1px solid #dddddd; border-collapse: collapse; margin-bottom: 20px; font-size: 14px;">
                    <thead>
                    <tr style="background-color: #f8f9fa;">
                        <th style="border: 1px solid #dddddd; text-align: left;">{#cartpay_col_item#}</th>
                        <th style="border: 1px solid #dddddd; text-align: center;">{#cartpay_col_qty#}</th>
                        <th style="border: 1px solid #dddddd; text-align: right;">{#cartpay_col_unit_price_ht#}</th>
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
                            <td style="border: 1px solid #dddddd; text-align: right;">{$item.unit_price|number_format:2:',':' '} €</td>
                            <td style="border: 1px solid #dddddd; text-align: right;">{$item.total_price|number_format:2:',':' '} €</td>
                        </tr>
                    {/foreach}
                    </tbody>
                    <tfoot>
                    <tr>
                        <td colspan="3" style="border: 1px solid #dddddd; text-align: right; padding-top: 15px;"><strong>{#cartpay_total_ht#} :</strong></td>
                        <td style="border: 1px solid #dddddd; text-align: right; padding-top: 15px;">{$cart.summary.total_ht|number_format:2:',':' '} €</td>
                    </tr>
                    {if $type_doc == 'order'}
                        <tr>
                            <td colspan="3" style="border: 1px solid #dddddd; text-align: right;"><strong>{#cartpay_shipping_ht#} :</strong></td>
                            <td style="border: 1px solid #dddddd; text-align: right;">{$cart.summary.total_shipping_ht|default:'0.00'|number_format:2:',':' '} €</td>
                        </tr>
                    {/if}
                    <tr>
                        <td colspan="3" style="border: 1px solid #dddddd; text-align: right;"><strong>{#cartpay_vat#} ({$cart.summary.tax_rate|number_format:2:',':' '}%) :</strong></td>
                        <td style="border: 1px solid #dddddd; text-align: right;">{$cart.summary.total_tax|number_format:2:',':' '} €</td>
                    </tr>
                    <tr style="background-color: #f8f9fa;">
                        <td colspan="3" style="border: 1px solid #dddddd; text-align: right; font-size: 16px;"><strong>{#cartpay_total_ttc#} :</strong></td>
                        <td style="border: 1px solid #dddddd; text-align: right; color: {$main_color|default:'#0d6efd'}; font-weight: bold; font-size: 16px;">{$cart.summary.total_ttc|number_format:2:',':' '} €</td>
                    </tr>
                    </tfoot>
                </table>

                <!-- ADRESSES -->
                <table width="100%" border="0" cellspacing="0" cellpadding="0" style="margin-bottom: 25px;">
                    <tr>
                        <td width="48%" valign="top">
                            <!-- ADRESSE DE FACTURATION -->
                            <h3 style="color: #444444; font-size: 18px;">{#cartpay_billing_address#}</h3>
                            <div style="background: #f8f9fa; border-left: 4px solid {$main_color|default:'#0d6efd'}; padding: 15px; font-size: 15px; line-height: 22px;">
                                {if !empty($address.company)}<strong>{$address.company}</strong><br>{/if}
                                {if !empty($address.vat_number)}{#cartpay_vat#} : {$address.vat_number}<br><br>{/if}
                                {$address.firstname} {$address.lastname}<br>
                                {$address.street}<br>
                                {$address.postcode} {$address.city}<br>
                                {$address.country}<br><br>
                                <span style="color: #666;">{#cartpay_phone_label#} :</span> {$address.phone|default:$smarty.config.cartpay_not_provided}<br>
                                <span style="color: #666;">{#cartpay_email_label#} :</span> <a href="mailto:{$address.email}" style="color: {$main_color|default:'#0d6efd'}; text-decoration: none;">{$address.email}</a>
                            </div>
                        </td>
                        <td width="4%"></td>
                        <td width="48%" valign="top">
                            <!-- ADRESSE DE LIVRAISON (Conditionnelle) -->
                            {if !empty($shippingAddress)}
                                <h3 style="color: #444444; font-size: 18px;">{#cartpay_shipping_address#}</h3>
                                <div style="background: #f8f9fa; border-left: 4px solid #198754; padding: 15px; font-size: 15px; line-height: 22px;">
                                    {if !empty($shippingAddress.company)}<strong>{$shippingAddress.company}</strong><br>{/if}
                                    {$shippingAddress.firstname} {$shippingAddress.lastname}<br>
                                    {$shippingAddress.street}<br>
                                    {$shippingAddress.postcode} {$shippingAddress.city}<br>
                                    {$shippingAddress.country}<br><br>
                                    <span style="color: #666;">{#cartpay_phone_label#} :</span> {$shippingAddress.phone|default:$smarty.config.cartpay_not_provided}<br>
                                </div>
                            {/if}
                        </td>
                    </tr>
                </table>

                <!-- INFO PAIEMENT (Uniquement si c'est une commande validée) -->
                {if $type_doc == 'order'}
                    <hr style="border:none; border-top: 1px solid #EEEEEE; margin: 25px 0;">

                    {if $payment_method == 'bank_wire'}
                        <h3 style="color: #444444; font-size: 18px;">{#cartpay_payment_instructions#}</h3>
                        <p>{#cartpay_bank_wire_intro#}</p>
                        <ul style="background: #fff8e1; padding: 15px 15px 15px 35px; border: 1px solid #ffe082; border-radius: 4px;">
                            <li style="margin-bottom: 5px;"><strong>{#cartpay_bank_owner#} :</strong> {$config.account_owner|default:$smarty.config.cartpay_to_configure}</li>
                            <li style="margin-bottom: 5px;"><strong>{#cartpay_bank_iban#} :</strong> {$config.bank_account|default:$smarty.config.cartpay_to_configure}</li>
                            {if !empty($config.bank_address)}<li style="margin-bottom: 5px;"><strong>{#cartpay_bank_name#} :</strong> {$config.bank_address|nl2br}</li>{/if}
                            <li><strong>{#cartpay_bank_communication#} :</strong> <span style="font-weight: bold; color: #d32f2f;">{$reference}</span></li>
                        </ul>
                        <p style="font-size: 14px; color: #777;">{#cartpay_bank_wire_notice#}</p>
                    {else}
                        {hook name="displayCartPaymentInstructions" payment_method=$payment_method reference=$reference}
                    {/if}
                {/if}

                <p style="margin-top: 30px;">{#cartpay_mail_goodbye#}</p>
            </td>
        </tr>
    </table>
{/block}