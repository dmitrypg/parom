import { setNetwork } from "../lib/trips.js";

// The administrator panel still uses the old API. EasyAdmin will replace both.
export default async function adminApi(a, params) {
  const response = await fetch("/admin/trip-api", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ ...params, a }),
    }),
    x = await response.json();
  if (x.error) throw Error(x.error);
  if (x.directions) setNetwork(x.directions, x.transports);
  return x;
}
