// Drink variants (size, sugar level, ice level).
// Keep the values in sync with Product::SIZES / SUGAR_LEVELS / ICE_LEVELS
// in backend/app/Models/Product.php. The first value is the default.

export const SIZES = ["Regular", "Large"] as const;
export const SUGAR_LEVELS = ["Normal", "Less", "No Sugar"] as const;
export const ICE_LEVELS = ["Normal", "Less", "No Ice"] as const;

export interface Variant {
  size?: string;
  sugar?: string;
  ice?: string;
}

export interface VariantOptions {
  has_size_option?: boolean | number;
  large_price_extra?: number;
  has_sugar_option?: boolean | number;
  has_ice_option?: boolean | number;
}

export function hasVariants(product: VariantOptions): boolean {
  return Boolean(product.has_size_option || product.has_sugar_option || product.has_ice_option);
}

export function defaultVariant(product: VariantOptions): Variant {
  const variant: Variant = {};
  if (product.has_size_option) variant.size = SIZES[0];
  if (product.has_sugar_option) variant.sugar = SUGAR_LEVELS[0];
  if (product.has_ice_option) variant.ice = ICE_LEVELS[0];
  return variant;
}

/** Extra price on top of the base price for the chosen variant. */
export function variantExtra(product: VariantOptions, variant?: Variant): number {
  if (product.has_size_option && variant?.size === "Large") {
    return Number(product.large_price_extra ?? 0);
  }
  return 0;
}

/** Human-readable label, e.g. "Large · Less Sugar · No Ice". */
export function formatVariant(variant?: Variant | null): string {
  if (!variant) return "";
  const parts: string[] = [];
  if (variant.size) parts.push(variant.size);
  if (variant.sugar) parts.push(variant.sugar === "No Sugar" ? "No Sugar" : `${variant.sugar} Sugar`);
  if (variant.ice) parts.push(variant.ice === "No Ice" ? "No Ice" : `${variant.ice} Ice`);
  return parts.join(" · ");
}

/** Cart line key: the same product with a different variant is a separate line. */
export function cartKey(id: number, variant?: Variant | null): string {
  if (!variant) return String(id);
  return [id, variant.size ?? "", variant.sugar ?? "", variant.ice ?? ""].join("|");
}

/** Key of an existing cart line (older carts saved before variants have no cartKey). */
export function lineKey(item: { id: number; cartKey?: string; variant?: Variant | null }): string {
  return item.cartKey ?? cartKey(item.id, item.variant);
}
