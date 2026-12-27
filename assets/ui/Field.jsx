import React from "react";

/**
 * Field with a label. kind is a type of <input>, "area", "check" or a list of [value, label] for <select>.
 * Without onChange the field keeps its own value, and the form reads it by name.
 */
export default function Field({ title, kind = "text", value, onChange, ...rest }) {
  const text = onChange
    ? { value: value ?? "", onChange: (e) => onChange(e.target.value) }
    : { defaultValue: value };
  if (kind === "check")
    return (
      <label>
        <input type="checkbox" checked={!!value} onChange={(e) => onChange(e.target.checked)} {...rest} />
        {title}
      </label>
    );
  return (
    <label>
      {title}
      {Array.isArray(kind) ? (
        <select {...text} {...rest}>
          {kind.map(([option, label], i) => (
            <option key={i} value={option}>
              {label}
            </option>
          ))}
        </select>
      ) : kind === "area" ? (
        <textarea rows={3} {...text} {...rest} />
      ) : (
        <input type={kind} {...text} {...rest} />
      )}
    </label>
  );
}
