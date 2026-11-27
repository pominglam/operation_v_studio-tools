Plamod reports in-stock availability for a product on your watch list.

Product: {{ $watch->product_name ?: $watch->plamod_sku }}
SKU: {{ $watch->plamod_sku }}
@if($priceStock)
Stock price: ${{ $priceStock }}
@endif

PDP: {{ $watch->pdp_url }}

You can disable this watch in the ERP under Plamod stock watch after you have handled restock.
