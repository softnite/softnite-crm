/**
 * Razorpay Checkout in the browser. Loads Razorpay's script once, opens the payment window and
 * resolves with Razorpay's answer (order id, payment id, signature) — the server checks that answer.
 * https://razorpay.com/docs/payments/payment-gateway/web-integration/standard/
 */
type CheckoutAnswer = { razorpay_order_id: string; razorpay_payment_id: string; razorpay_signature: string };
type CheckoutOptions = {
    key: string; order_id: string; amount: number; currency: string; name: string; description: string;
    prefill: { name?: string; email?: string; contact?: string | null };
};
type RazorpayCtor = new (options: object) => { open: () => void; on: (event: string, cb: (e: unknown) => void) => void };

let loading: Promise<void> | null = null;

function loadScript(): Promise<void> {
    loading ??= new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = 'https://checkout.razorpay.com/v1/checkout.js';
        s.onload = () => resolve();
        s.onerror = () => {
            loading = null;
            reject(new Error('Could not load Razorpay. Check the internet and try again.'));
        };
        document.head.appendChild(s);
    });

    return loading;
}

/** Resolves when paid, rejects with "closed" when the person closes the window without paying. */
export async function payWithRazorpay(options: CheckoutOptions): Promise<CheckoutAnswer> {
    await loadScript();
    const Razorpay = (window as unknown as { Razorpay: RazorpayCtor }).Razorpay;

    return new Promise((resolve, reject) => {
        const checkout = new Razorpay({
            ...options,
            prefill: { ...options.prefill, contact: options.prefill.contact ?? undefined },
            theme: { color: '#F23E31' },
            handler: (answer: CheckoutAnswer) => resolve(answer),
            modal: { ondismiss: () => reject(new Error('closed')) },
        });
        checkout.on('payment.failed', () => reject(new Error('The payment failed. No money was taken from the wallet.')));
        checkout.open();
    });
}
