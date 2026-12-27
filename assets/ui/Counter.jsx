import React from "react";
import { Minus, Plus, UsersRound } from "lucide-react";
import { count } from "../lib/format.js";

/** Number of passengers from 1 to max. */
export default function Counter({ value, max, onChange }) {
  return (
    <div className="field count">
      <UsersRound />
      <span>{count(value, "пассажир", "пассажира", "пассажиров")}</span>
      <button
        aria-label="Уменьшить"
        type="button"
        disabled={value <= 1}
        onClick={() => onChange(value - 1)}
      >
        <Minus />
      </button>
      <button
        type="button"
        aria-label="Увеличить"
        disabled={value >= max}
        onClick={() => onChange(value + 1)}
      >
        <Plus />
      </button>
    </div>
  );
}
