/**
 * Base URL backend Laravel.
 *
 * Diatur lewat env var NEXT_PUBLIC_API_URL (lihat .env.example), contoh:
 *   NEXT_PUBLIC_API_URL=https://api.kopikuy.example.com
 *
 * Jika tidak diisi, dipakai host yang sedang membuka website dengan port 8000
 * (supaya tetap bisa diakses dari HP di jaringan yang sama saat development).
 */
export function getApiBaseUrl(): string {
  const envUrl = process.env.NEXT_PUBLIC_API_URL;
  if (envUrl) return envUrl.replace(/\/+$/, "");

  const host =
    typeof window !== "undefined"
      ? window.location.hostname === "localhost"
        ? "127.0.0.1"
        : window.location.hostname
      : "127.0.0.1";
  return `http://${host}:8000`;
}
