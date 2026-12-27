import React from "react";
import { Mail } from "lucide-react";

/** On a test site the server gives the address, and the visitor cannot change it. */
export default function MailField({ value, onChange, preview }) {
  return (
    <label>
      {preview ? "Тестовая почта" : "Электронная почта"}
      <div className="field">
        <Mail />
        <input
          required
          type="email"
          readOnly={preview}
          autoComplete="email"
          placeholder={preview ? "Тестовый адрес" : "name@example.ru"}
          value={value}
          onChange={(e) => onChange(e.target.value)}
        />
      </div>
    </label>
  );
}
