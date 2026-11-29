import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import type { CartLine, Product, Variant } from '../types';

interface CartValue {
  lines: CartLine[];
  add: (product: Product, quantity?: number, variant?: Variant) => void;
  remove: (productId: number, variantId?: number) => void;
  clear: () => void;
  clearStore: (storeId: number) => void;
  total: number;
  /** Carrinho agrupado por loja: cada loja vira um pedido (como no Mercado Livre). */
  byStore: Map<number, CartLine[]>;
}

const CartContext = createContext<CartValue | null>(null);
const KEY = 'lnr_cart';

const sameLine = (l: CartLine, productId: number, variantId?: number) =>
  l.product.id === productId && (l.variant?.id ?? 0) === (variantId ?? 0);

export const linePrice = (l: CartLine) => Number(l.variant?.current_price ?? l.product.current_price);

export function CartProvider({ children }: { children: ReactNode }) {
  const [lines, setLines] = useState<CartLine[]>(() => {
    try {
      return JSON.parse(localStorage.getItem(KEY) ?? '[]') as CartLine[];
    } catch {
      return [];
    }
  });

  useEffect(() => {
    try {
      localStorage.setItem(KEY, JSON.stringify(lines));
    } catch {
      /* armazenamento indisponível: o carrinho vive só em memória */
    }
  }, [lines]);

  const value = useMemo<CartValue>(() => {
    const byStore = new Map<number, CartLine[]>();
    for (const line of lines) {
      const list = byStore.get(line.product.store.id) ?? [];
      list.push(line);
      byStore.set(line.product.store.id, list);
    }

    return {
      lines,
      byStore,
      total: lines.reduce((sum, l) => sum + linePrice(l) * l.quantity, 0),
      add: (product, quantity = 1, variant) =>
        setLines((prev) => {
          const limit = variant?.stock ?? product.stock;
          const existing = prev.find((l) => sameLine(l, product.id, variant?.id));
          if (!existing) return [...prev, { product, variant, quantity: Math.min(quantity, limit) }];
          return prev.map((l) =>
            sameLine(l, product.id, variant?.id) ? { ...l, quantity: Math.min(l.quantity + quantity, limit) } : l,
          );
        }),
      remove: (productId, variantId) => setLines((prev) => prev.filter((l) => !sameLine(l, productId, variantId))),
      clear: () => setLines([]),
      clearStore: (storeId) => setLines((prev) => prev.filter((l) => l.product.store.id !== storeId)),
    };
  }, [lines]);

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>;
}

export function useCart(): CartValue {
  const ctx = useContext(CartContext);
  if (!ctx) throw new Error('useCart deve ser usado dentro de <CartProvider>');
  return ctx;
}
