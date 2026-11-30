"use client";

import { createContext, useContext, useState, useEffect } from "react";
import { toast } from "react-hot-toast";
import { useAuth } from "@/contexts/AuthContext";
import { Variant, cartKey, lineKey, variantExtra } from "@/lib/variant";

const CartContext = createContext<any>(null);

// ⬇️ INI HARUS DEFAULT EXPORT
export function CartProvider({ children }: any) {
  const [cart, setCart] = useState<any[]>([]);
  const [hasLoaded, setHasLoaded] = useState(false);
  const { user } = useAuth();
  const [prevUser, setPrevUser] = useState<any>(null);

  // Load from localStorage on mount (Client-side only)
  useEffect(() => {
    const savedCart = localStorage.getItem("cart");
    if (savedCart) {
      try {
        setCart(JSON.parse(savedCart));
      } catch (e) {
        console.error("Failed to parse saved cart", e);
      }
    }
    setHasLoaded(true);
  }, []);

  // Save to localStorage when cart changes (after loading has finished)
  useEffect(() => {
    if (hasLoaded) {
      localStorage.setItem("cart", JSON.stringify(cart));
    }
  }, [cart, hasLoaded]);

  // Clear cart when user transitions from logged-in to logged-out (logout)
  useEffect(() => {
    if (hasLoaded && prevUser && !user) {
      setCart([]);
      localStorage.removeItem("cart");
    }
    setPrevUser(user);
  }, [user, hasLoaded, prevUser]);

  // `variant` is optional: products without options are added as before.
  // `price` on a cart line is the unit price including the variant extra;
  // `base_price` keeps the product's own price.
  const addToCart = (item: any, variant?: Variant) => {
    const basePrice = item.base_price ?? item.price;
    const key = cartKey(item.id, variant);

    setCart((prev) => {
      const exist = prev.find((i) => lineKey(i) === key);

      if (exist) {
        return prev.map((i) =>
          lineKey(i) === key ? { ...i, qty: i.qty + 1 } : i
        );
      }
      return [
        ...prev,
        {
          ...item,
          cartKey: key,
          variant: variant ?? null,
          base_price: basePrice,
          price: basePrice + variantExtra(item, variant),
          qty: 1,
        },
      ];
    });

    toast.success(
      <span>✅ Item successfully added<br/>to cart</span>, 
      { duration: 3000 }
    );
  };

  // `key` is the cart line key (see lineKey in lib/variant.ts).
  const updateQty = (key: string, delta: number) => {
    setCart((prev) => prev.map(item => {
      if (lineKey(item) === key) {
        return { ...item, qty: Math.max(0, item.qty + delta) };
      }
      return item;
    }).filter(item => item.qty > 0));
  };

  const removeFromCart = (key: string) => {
    setCart(prev => prev.filter(item => lineKey(item) !== key));
  };

  const clearCart = () => {
    setCart([]);
  };

  return (
    <CartContext.Provider value={{ cart, addToCart, updateQty, removeFromCart, clearCart }}>
      {children}
    </CartContext.Provider>
  );
}

export const useCart = () => useContext(CartContext);