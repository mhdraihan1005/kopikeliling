"use client";

import { useEffect, useState } from "react";
import { X } from "lucide-react";
import {
  ICE_LEVELS,
  SIZES,
  SUGAR_LEVELS,
  Variant,
  VariantOptions,
  defaultVariant,
  variantExtra,
} from "@/lib/variant";

interface Product extends VariantOptions {
  id: number;
  name: string;
  price: number;
}

// Lets the customer pick size, sugar level and ice level before adding a
// drink to the cart. Only the options the product offers are shown.
export default function VariantModal({
  product,
  onClose,
  onConfirm,
}: {
  product: Product | null;
  onClose: () => void;
  onConfirm: (variant: Variant) => void;
}) {
  const [variant, setVariant] = useState<Variant>({});

  useEffect(() => {
    if (product) setVariant(defaultVariant(product));
  }, [product]);

  if (!product) return null;

  const unitPrice = product.price + variantExtra(product, variant);
  const largeExtra = Number(product.large_price_extra ?? 0);

  const OptionGroup = ({
    label,
    field,
    values,
    hint,
  }: {
    label: string;
    field: keyof Variant;
    values: readonly string[];
    hint?: (value: string) => string | null;
  }) => (
    <div className="space-y-2">
      <p className="text-[10px] font-black uppercase tracking-widest text-zinc-500">{label}</p>
      <div className="flex gap-2">
        {values.map((value) => (
          <button
            key={value}
            type="button"
            onClick={() => setVariant((v) => ({ ...v, [field]: value }))}
            className={`flex-1 py-2 px-2 text-xs font-bold rounded-xl border transition-all ${
              variant[field] === value
                ? "bg-amber-500 border-amber-500 text-black shadow-lg shadow-amber-500/10"
                : "bg-zinc-900 border-white/10 text-zinc-300 hover:text-white hover:border-white/20"
            }`}
          >
            {value}
            {hint?.(value) && <span className="block text-[10px] font-semibold opacity-70">{hint(value)}</span>}
          </button>
        ))}
      </div>
    </div>
  );

  return (
    <div className="fixed inset-0 z-[60] flex items-end sm:items-center justify-center p-4">
      <div className="absolute inset-0 bg-black/60 backdrop-blur-sm" onClick={onClose} />
      <div className="relative w-full max-w-sm bg-zinc-950 border border-white/10 rounded-3xl shadow-2xl p-6 space-y-5">
        <div className="flex items-start justify-between gap-4">
          <div>
            <h3 className="text-lg font-bold text-white leading-tight">{product.name}</h3>
            <p className="text-xs text-zinc-500 mt-1">Choose your preference</p>
          </div>
          <button
            onClick={onClose}
            className="p-2 -m-2 text-zinc-500 hover:text-white hover:bg-white/5 rounded-full transition-colors"
          >
            <X size={18} />
          </button>
        </div>

        {product.has_size_option ? (
          <OptionGroup
            label="Size"
            field="size"
            values={SIZES}
            hint={(value) => (value === "Large" && largeExtra > 0 ? `+Rp ${largeExtra.toLocaleString()}` : null)}
          />
        ) : null}
        {product.has_sugar_option ? <OptionGroup label="Sugar" field="sugar" values={SUGAR_LEVELS} /> : null}
        {product.has_ice_option ? <OptionGroup label="Ice" field="ice" values={ICE_LEVELS} /> : null}

        <button
          onClick={() => onConfirm(variant)}
          className="w-full bg-gradient-to-r from-amber-600 to-amber-700 hover:from-amber-500 hover:to-amber-600 text-white font-black py-3.5 rounded-2xl shadow-xl shadow-amber-900/40 transition-all"
        >
          Add to Cart · Rp {unitPrice.toLocaleString()}
        </button>
      </div>
    </div>
  );
}
