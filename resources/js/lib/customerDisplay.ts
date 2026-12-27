/** What the cashier's tab shows the customer's screen, sent between tabs of the same browser. */
export type DisplayState =
    | {
          kind: 'cart';
          items: { name: string; qty: number; total: number; promotion: string | null }[];
          subtotal: number;
          discount: number;
          tax: number;
          total: number;
      }
    | { kind: 'paid'; receiptNo: string; total: number; paid: number; change: number };

export const DISPLAY_CHANNEL = 'pos-customer-display';
