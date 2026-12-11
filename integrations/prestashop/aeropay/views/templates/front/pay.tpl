{extends file='page.tpl'}

{block name='page_title'}Paga tu pedido {$aeropay_reference|escape:'html':'UTF-8'}{/block}

{block name='page_content'}
  <div class="aeropay-box" id="aeropay-box">
    {if $aeropay_cancelled}
      <p>El cobro venció sin pago y el pedido se canceló. Vuelve a comprar para generar un QR nuevo.</p>
    {else}
      {if $aeropay_redirect}
        <p><a class="btn btn-primary" href="{$aeropay_redirect|escape:'html':'UTF-8'}">Completar el pago</a></p>
      {else}
        <p>Escanea el QR con tu app bancaria.</p>
        <img class="aeropay-qr" src="{$aeropay_image|escape:'html':'UTF-8'}" alt="Código QR de pago">
      {/if}
      <p class="aeropay-total">{$aeropay_total|escape:'html':'UTF-8'}</p>
      <p id="aeropay-message">Esperando confirmación del pago...</p>
    {/if}
  </div>
{/block}
