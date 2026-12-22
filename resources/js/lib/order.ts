export type BranchSummary = {
    id: number;
    code: string;
    name: string;
    address: string | null;
    phone: string | null;
    cash_float: number;
    is_active: boolean;
    opens_at: string;
    closes_at: string;
};

export type BranchOption = {
    id: number;
    code: string;
    name: string;
};

export type OrderItemModifier = {
    modifier_name: string;
    price_delta: number;
};

export type OrderItem = {
    id: number;
    kitchen_minutes?: number | null;
    product_name: string;
    variant_name: string | null;
    quantity: number;
    unit_price: number;
    line_total: number;
    note: string | null;
    modifiers: OrderItemModifier[];
};

export type OrderPayment = {
    id: number;
    method: string;
    amount: number;
    qris_amount?: number | null;
    cash_received: number | null;
    change_amount: number | null;
    status: string;
    paid_at: string | null;
    voided_at: string | null;
};

export type PosOrder = {
    id: number;
    order_number: string;
    branch_id: number;
    branch: BranchSummary | null;
    channel: string;
    table_number: string | null;
    customer_name: string | null;
    note: string | null;
    status: string;
    payment_status: string;
    subtotal: number;
    total: number;
    delivery_fee: number;
    delivery_status: string | null;
    courier_name: string | null;
    courier_service: string | null;
    tracking_url: string | null;
    created_at: string | null;
    accepted_at: string | null;
    items: OrderItem[];
    payment: OrderPayment | null;
};

export type OrderRow = PosOrder & {
    qris_remaining: number | null;
    refund_proofs?: { id: number; reference: string }[];
    refund_remaining: number;
    refunded_amount: number;
    unreconciled_late_amount: number;
    can_retry_shipment: boolean;
    void_requires_stock_choice: boolean;
    can: {
        pay: boolean;
        cancel: boolean;
        void: boolean;
    };
};

export type BranchOpeningStatus = {
    opens_at: string;
    closes_at: string;
    is_open: boolean;
    is_closed_all_day: boolean;
};
