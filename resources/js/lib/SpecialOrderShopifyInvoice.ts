export const SHOPIFY_DEPOSIT_INVOICE_LINE_TITLE = 'toys';

export function shopifyInvoiceLineTitle(
  kind: 'deposit' | 'balance',
  productName: string | null | undefined,
): string {
  if (kind === 'deposit') {
    return SHOPIFY_DEPOSIT_INVOICE_LINE_TITLE;
  }

  const stripped = (productName ?? '')
    .trim()
    .replace(/^(Deposit|Balance|toys)\s*[—–-]\s*/i, '')
    .replace(/^toys$/i, '')
    .trim();

  return stripped === '' ? 'Special order' : stripped;
}
