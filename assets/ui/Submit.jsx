import React from "react";

/** Button that is off while a request runs. busyText replaces the label for that time. */
export default function Submit({ busy, busyText, disabled, className = "primary", children, ...rest }) {
  return (
    <button className={className} disabled={busy || disabled} {...rest}>
      {busy && busyText ? busyText : children}
    </button>
  );
}
