export interface Store {
  id: number;
  name: string;
  slug: string;
  description: string | null;
  logo_url: string | null;
  city: string;
  state: string;
  neighborhood: string | null;
  address: string | null;
  zip: string | null;
  lat: number | null;
  lng: number | null;
  whatsapp: string | null;
  handling_time_hours: number;
  vacation_mode: boolean;
  accepts_pay_on_pickup: boolean;
  offers_pickup: boolean;
  offers_local_delivery: boolean;
  local_delivery_radius_km: number;
  local_delivery_fee: string;
}

export interface ProductImage {
  id: number;
  url: string;
}

export type ListingType = 'classic' | 'premium';

export interface Variant {
  id: number;
  options: Record<string, string>;
  label: string;
  sku: string | null;
  price: string | null;
  current_price: string;
  stock: number;
  active: boolean;
}

export interface Product {
  id: number;
  title: string;
  slug: string;
  description: string | null;
  price: string;
  promo_price: string | null;
  promo_ends_at: string | null;
  current_price: string;
  on_sale: boolean;
  stock: number;
  sku: string | null;
  category_id: number | null;
  condition: 'new' | 'used';
  status: 'active' | 'paused';
  listing_type: ListingType;
  sold_count: number;
  views_count: number;
  distance_km?: number;
  reviews_count?: number;
  reviews_avg_rating?: string | null;
  images: ProductImage[];
  variants?: Variant[];
  variants_count?: number;
  store: Pick<Store, 'id' | 'name' | 'slug' | 'city' | 'state' | 'neighborhood'> &
    Partial<Pick<Store, 'offers_pickup' | 'offers_local_delivery' | 'accepts_pay_on_pickup'>> & {
      accepts_online_payments?: boolean;
    };
}

export type PaymentMethod = 'pix' | 'card' | 'on_pickup';

export interface Payment {
  id: number;
  method: 'pix' | 'card';
  status: 'pending' | 'approved' | 'rejected' | 'cancelled' | 'refunded';
  pix_copy_paste: string | null;
  pix_qr_base64: string | null;
  checkout_url: string | null;
  expires_at: string | null;
}

export interface Category {
  id: number;
  parent_id: number | null;
  name: string;
  slug: string;
  children?: Category[];
}

export interface Paginated<T> {
  data: T[];
  current_page: number;
  last_page: number;
  total: number;
}

export interface User {
  id: number;
  name: string;
  email: string;
  role: 'buyer' | 'seller' | 'master';
  notify_email?: boolean;
  store?: Store | null;
}

export interface ErpConnection {
  id: number;
  provider: string;
  status: 'active' | 'error' | 'disabled';
  last_synced_at: string | null;
  logs_count: number;
  settings?: { webhook_secret?: string } | null;
}

export interface ErpLog {
  id: number;
  type: string;
  status: 'success' | 'error';
  message: string | null;
  created_at: string;
}

export interface CartLine {
  product: Product;
  variant?: Variant;
  quantity: number;
}

export type OrderStatus =
  | 'pending'
  | 'paid'
  | 'preparing'
  | 'ready_for_pickup'
  | 'out_for_delivery'
  | 'completed'
  | 'cancelled';

export interface OrderItem {
  id: number;
  product_id: number;
  variant_id?: number | null;
  variant_label?: string | null;
  title: string;
  unit_price: string;
  quantity: number;
}

export interface Order {
  id: number;
  status: OrderStatus;
  delivery_method: 'pickup' | 'local_delivery';
  payment_method: PaymentMethod;
  expires_at: string | null;
  subtotal: string;
  discount: string;
  shipping_fee: string;
  commission: string;
  total: string;
  delivery_address: { text?: string } | null;
  carrier: string | null;
  tracking_code: string | null;
  label_printed_at: string | null;
  cancel_reason: string | null;
  created_at: string;
  allowed_next: OrderStatus[];
  items: OrderItem[];
  buyer?: { id: number; name: string; phone: string | null };
  store?: { id: number; name: string; slug: string; whatsapp: string | null };
  reviews?: { id: number; product_id: number; rating: number }[];
}

export interface ShippingLabel {
  order_id: number;
  code: string;
  delivery_method: 'pickup' | 'local_delivery';
  sender: { name: string; address: string | null; neighborhood: string | null; city: string; state: string; zip: string | null; phone: string | null };
  recipient: { name: string; phone: string | null; address: string | null };
  items: { quantity: number; title: string; variant: string | null }[];
  total_quantity: number;
  carrier: string | null;
  tracking_code: string | null;
  created_at: string | null;
}

export interface Question {
  id: number;
  question: string;
  answer: string | null;
  answered_at: string | null;
  created_at: string;
  author?: { id: number; name: string };
  product?: { id: number; title: string; slug: string };
}

export interface Review {
  id: number;
  rating: number;
  comment: string | null;
  created_at: string;
  author?: { id: number; name: string };
  product?: { id: number; title: string; slug: string };
}

export interface Coupon {
  id: number;
  code: string;
  type: 'percent' | 'fixed';
  value: string;
  min_order: string;
  max_uses: number | null;
  used_count: number;
  starts_at: string | null;
  ends_at: string | null;
  active: boolean;
}

export type ReputationLevel = 'new' | 'excellent' | 'good' | 'regular' | 'attention';

export interface Reputation {
  level: ReputationLevel;
  rating: number | null;
  reviews_count: number;
  completed_orders: number;
  cancellation_rate: number;
  answer_rate: number;
}

export interface Dashboard {
  period_days: number;
  revenue: number;
  commission: number;
  net: number;
  orders_count: number;
  avg_ticket: number;
  status_counts: Partial<Record<OrderStatus, number>>;
  to_ship: number;
  daily: { date: string; revenue: number; orders: number }[];
  top_products: { product_id: number; title: string; quantity: string; revenue: string }[];
  low_stock: { id: number; title: string; stock: number }[];
  unanswered_questions: number;
  reputation: Reputation;
}

export interface Invoice {
  id: number;
  source: 'manual' | 'erp';
  status: 'processing' | 'issued' | 'error';
  number: string | null;
  series: string | null;
  access_key: string | null;
  issued_at: string | null;
  error: string | null;
  has_pdf: boolean;
  has_xml: boolean;
}
