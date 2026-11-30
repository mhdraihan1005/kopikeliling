"use client";

import { getApiBaseUrl } from "@/lib/api";
import { X, Plus, Minus, Trash2 } from "lucide-react";
import { useCart } from "@/contexts/CartContext";
import { useAuth } from "@/contexts/AuthContext";
import { useState, useEffect } from "react";
import { toast } from "react-hot-toast";
import { formatVariant, lineKey } from "@/lib/variant";

export default function CartSidebar({
  isOpen,
  onClose,
}: {
  isOpen: boolean;
  onClose: () => void;
}) {
  const { cart, updateQty, removeFromCart, clearCart } = useCart();
  const { user } = useAuth();
  const [isCheckingOut, setIsCheckingOut] = useState(false);
  const [fulfillmentType, setFulfillmentType] = useState<"Dine In" | "Pickup">("Dine In");
  const [tableNumber, setTableNumber] = useState("");
  const [guestName, setGuestName] = useState("");
  const [isNewUser, setIsNewUser] = useState(false);
  const [isShopClosed, setIsShopClosed] = useState(false);

  useEffect(() => {
    const fetchSettings = async () => {
      try {
        const res = await fetch(`${getApiBaseUrl()}/api/settings`);
        if (res.ok) {
          const data = await res.json();
          setIsShopClosed(data.shop_status === "closed");
        }
      } catch (e) {
        console.error("Failed to fetch settings", e);
      }
    };
    fetchSettings();
  }, [isOpen]);

  useEffect(() => {
    const checkNewUser = async () => {
      if (!user) {
        setIsNewUser(false);
        return;
      }
      try {
        // Ask the backend directly (same rule it uses when charging) instead of
        // downloading the whole order history. Needs the login token.
        const token = localStorage.getItem("token");
        const res = await fetch(`${getApiBaseUrl()}/api/user/first-order-discount`, {
          headers: token ? { "Authorization": `Bearer ${token}` } : {}
        });
        if (res.ok) {
          const data = await res.json();
          setIsNewUser(Boolean(data.eligible));
        }
      } catch (e) {
        console.error("Failed to check new user status", e);
      }
    };
    checkNewUser();
  }, [user]);

  const totalItems = cart.reduce((acc: number, item: any) => acc + item.qty, 0);
  const totalPrice = cart.reduce((acc: number, item: any) => acc + (item.price * item.qty), 0);
  const discount = isNewUser ? Math.round(totalPrice * 0.20) : 0;
  const finalPrice = totalPrice - discount;

  const handleCheckout = async () => {
    try {
      setIsCheckingOut(true);

      // Guest Name validation
      if (!user && !guestName.trim()) {
        toast.error("Please enter your name!");
        setIsCheckingOut(false);
        return;
      }

      // Table Number validation for Dine In
      if (fulfillmentType === "Dine In" && !tableNumber.trim()) {
        toast.error("Please enter your table number!");
        setIsCheckingOut(false);
        return;
      }
      
      const orderPayload = {
        user_id: user ? parseInt(user.id) : null,
        total_price: finalPrice,
        items: cart,
        fulfillment_type: fulfillmentType,
        table_number: fulfillmentType === "Dine In" ? tableNumber : null,
        guest_name: user ? null : guestName,
      };

      const token = localStorage.getItem("token");
      const res = await fetch(`${getApiBaseUrl()}/api/orders`, {
        method: "POST",
        headers: { 
          "Content-Type": "application/json",
          ...(token ? { "Authorization": `Bearer ${token}` } : {})
        },
        body: JSON.stringify(orderPayload),
      });

      if (!res.ok) throw new Error("Checkout failed");

      const data = await res.json();
      
      const redirectUrl = user ? '/riwayat' : `/invoice/${data.order.id}`;

      if (data.snap_token) {
        // @ts-ignore
        window.snap.pay(data.snap_token, {
          onSuccess: async function (result: any) {
            try {
              const token = localStorage.getItem("token");
              await fetch(`${getApiBaseUrl()}/api/orders/${data.order.id}/status`, {
                method: "PUT",
                headers: { 
                  "Content-Type": "application/json",
                  ...(token ? { "Authorization": `Bearer ${token}` } : {})
                },
                body: JSON.stringify({ 
                  payment_status: 'Paid', 
                  status: 'Processing',
                  midtrans_order_id: result.order_id
                }),
              });
            } catch (e) {
              console.error('Failed to update status', e);
            }
            toast.success("Payment Successful! Order is being processed.");
            clearCart();
            setTimeout(() => {
              window.location.href = redirectUrl;
            }, 1000);
          },
          onPending: function (result: any) {
            toast("Waiting for your payment!", { icon: "⏳" });
            clearCart();
            setTimeout(() => {
              window.location.href = redirectUrl;
            }, 1000);
          },
          onError: function (result: any) {
            toast.error("Payment Failed!");
            setIsCheckingOut(false);
          },
          onClose: function () {
            toast.error("You have not completed the payment");
            setIsCheckingOut(false);
            clearCart(); // also empty since order already created in DB
            setTimeout(() => {
              window.location.href = redirectUrl;
            }, 1000);
          }
        });
      } else {
        toast.success("Checkout Successful! Order is being processed.");
        setTimeout(() => {
          window.location.href = redirectUrl;
        }, 1000);
      }

    } catch (err) {
      toast.error("An error occurred while processing the order.");
    } finally {
      setIsCheckingOut(false);
    }
  };

  const getItemImageUrl = (item: any) => {
    let url = "";
    if (item.images && item.images.length > 0) {
      url = item.images[0].image_url;
    } else if (item.image) {
      url = item.image;
    }
    
    if (!url) return null;
    
    if (url.startsWith('/storage/')) {
      return `${getApiBaseUrl()}${url}`;
    }
    if (!url.startsWith('http') && !url.startsWith('/')) return `/${url}`;
    return url;
  };

  return (
    <>
      {/* Background Overlay */}
      {isOpen && (
        <div
          className="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm transition-opacity"
          onClick={onClose}
        />
      )}

      {/* Sidebar Panel */}
      <div
        className={`fixed top-0 right-0 z-50 h-full w-full sm:w-[400px] bg-zinc-950/95 backdrop-blur-xl border-l border-white/5 shadow-2xl transform transition-transform duration-300 ease-in-out flex flex-col ${
          isOpen ? "translate-x-0" : "translate-x-full"
        }`}
      >
        <div className="flex items-center justify-between p-6 border-b border-white/5">
          <h2 className="text-xl font-bold text-white flex items-center gap-2">
            My Cart
            <span className="bg-amber-500 text-black text-[10px] font-black py-0.5 px-2 rounded-full uppercase tracking-wider">
              {totalItems} items
            </span>
          </h2>
          <button
            onClick={onClose}
            className="p-2 text-zinc-500 hover:text-white hover:bg-white/5 rounded-full transition-colors"
          >
            <X size={20} />
          </button>
        </div>

        <div className="flex-1 overflow-y-auto p-6">
          {cart.length === 0 ? (
            <div className="h-full flex flex-col items-center justify-center text-zinc-600 gap-4">
              <div className="w-24 h-24 bg-white/5 rounded-3xl flex items-center justify-center border border-white/5">
                <Trash2 size={40} className="text-zinc-700" />
              </div>
              <p className="text-lg font-medium text-zinc-500">Cart is empty</p>
              <button onClick={onClose} className="mt-2 text-amber-500 hover:text-amber-400 font-bold tracking-tight">
                Let&apos;s order some coffee now!
              </button>
            </div>
          ) : (
            <div className="flex flex-col gap-4">
              {cart.map((item: any) => (
                <div key={lineKey(item)} className="flex gap-4 p-4 bg-white/[0.03] rounded-2xl border border-white/5 hover:border-white/10 transition-colors group">
                  {getItemImageUrl(item) ? (
                    <img 
                      src={getItemImageUrl(item)!} 
                      alt={item.name} 
                      className="w-16 h-16 rounded-xl object-cover flex-shrink-0 group-hover:scale-105 transition-transform shadow-lg shadow-black/40"
                    />
                  ) : (
                    <div className="w-16 h-16 rounded-xl bg-gradient-to-br from-amber-600 to-amber-800 flex-shrink-0 flex items-center justify-center shadow-lg shadow-amber-900/20 group-hover:scale-105 transition-transform">
                      <span className="text-white font-black text-lg">{item.name.charAt(0)}</span>
                    </div>
                  )}
                  <div className="flex-1 flex flex-col justify-between">
                    <div>
                      <h3 className="font-bold text-white tracking-tight leading-none">{item.name}</h3>
                      {formatVariant(item.variant) && (
                        <p className="text-zinc-400 text-[11px] mt-1">{formatVariant(item.variant)}</p>
                      )}
                      <p className="text-amber-500 font-black text-sm mt-1">Rp {item.price.toLocaleString()}</p>
                    </div>
                    <div className="flex items-center gap-3 mt-3">
                      <div className="flex items-center gap-3 bg-white/5 rounded-lg border border-white/5 px-2 py-1 shadow-inner">
                        <button onClick={() => updateQty(lineKey(item), -1)} className="text-zinc-500 hover:text-amber-500 transition-colors"><Minus size={14}/></button>
                        <span className="text-sm font-bold w-4 text-center text-white">{item.qty}</span>
                        <button onClick={() => updateQty(lineKey(item), 1)} className="text-zinc-500 hover:text-amber-500 transition-colors"><Plus size={14}/></button>
                      </div>
                      <button onClick={() => removeFromCart(lineKey(item))} className="text-xs text-rose-500 hover:text-rose-400 ml-auto font-bold uppercase tracking-tighter">
                        Delete
                      </button>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>

        {cart.length > 0 && (
          <div className="p-6 border-t border-white/5 bg-white/[0.02] space-y-4">
            {/* Fulfillment and Table/Guest details selection */}
            <div className="space-y-4 border-b border-white/5 pb-4">
              <div className="flex gap-2 p-1 bg-zinc-900 rounded-xl border border-white/5">
                <button
                  type="button"
                  onClick={() => setFulfillmentType("Dine In")}
                  className={`flex-1 py-2 text-xs font-bold rounded-lg transition-all ${
                    fulfillmentType === "Dine In"
                      ? "bg-amber-500 text-black shadow-lg shadow-amber-500/10"
                      : "text-zinc-400 hover:text-white"
                  }`}
                >
                  Dine In
                </button>
                <button
                  type="button"
                  onClick={() => setFulfillmentType("Pickup")}
                  className={`flex-1 py-2 text-xs font-bold rounded-lg transition-all ${
                    fulfillmentType === "Pickup"
                      ? "bg-amber-500 text-black shadow-lg shadow-amber-500/10"
                      : "text-zinc-400 hover:text-white"
                  }`}
                >
                  Pickup
                </button>
              </div>

              {!user && (
                <div className="flex flex-col gap-1.5">
                  <label className="text-[10px] font-black uppercase tracking-widest text-zinc-500">Customer Name</label>
                  <input
                    type="text"
                    value={guestName}
                    onChange={(e) => setGuestName(e.target.value)}
                    placeholder="Enter your name..."
                    className="w-full bg-zinc-900 border border-white/10 rounded-xl px-3 py-2 text-white text-xs outline-none focus:border-amber-500 transition-colors"
                  />
                </div>
              )}

              {fulfillmentType === "Dine In" && (
                <div className="flex flex-col gap-1.5">
                  <label className="text-[10px] font-black uppercase tracking-widest text-zinc-500">Table Number</label>
                  <input
                    type="text"
                    value={tableNumber}
                    onChange={(e) => setTableNumber(e.target.value)}
                    placeholder="Enter table number (e.g. 5)..."
                    className="w-full bg-zinc-900 border border-white/10 rounded-xl px-3 py-2 text-white text-xs outline-none focus:border-amber-500 transition-colors"
                  />
                </div>
              )}
            </div>

            {isNewUser && (
              <div className="space-y-1.5 border-b border-white/5 pb-3 mb-3 text-xs font-bold">
                <div className="flex justify-between text-zinc-400">
                  <span>Subtotal</span>
                  <span>Rp {totalPrice.toLocaleString()}</span>
                </div>
                <div className="flex justify-between text-emerald-500">
                  <span>Welcome Member Discount (20%)</span>
                  <span>-Rp {discount.toLocaleString()}</span>
                </div>
              </div>
            )}

            <div className="flex items-center justify-between mb-5">
              <span className="text-zinc-500 font-bold uppercase text-[10px] tracking-widest">Total Payment</span>
              <span className="text-2xl font-black text-white">Rp {finalPrice.toLocaleString()}</span>
            </div>

            {isShopClosed && (
              <div className="p-3 bg-rose-600/10 border border-rose-500/20 text-rose-500 rounded-xl text-center text-xs font-bold mb-4">
                Sorry, we are currently closed. New orders cannot be placed.
              </div>
            )}

            <button 
              onClick={handleCheckout}
              disabled={isCheckingOut || isShopClosed}
              className="w-full bg-gradient-to-r from-amber-600 to-amber-700 hover:from-amber-500 hover:to-amber-600 disabled:opacity-50 disabled:pointer-events-none text-white font-black py-4 rounded-2xl shadow-xl shadow-amber-900/40 transition-all hover:-translate-y-1 active:translate-y-0"
            >
              {isShopClosed ? "Shop is Closed" : isCheckingOut ? "Processing..." : "Continue to Payment"}
            </button>
          </div>
        )}
      </div>
    </>
  );
}
