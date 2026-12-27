import React from "react";

/** doc is [title, address, version]. */
export default function DocLink({ doc: [title, url] }) {
  return (
    <a href={url} download={title + ".pdf"}>
      {title}
    </a>
  );
}
