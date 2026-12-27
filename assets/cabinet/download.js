export async function excel() {
  return (await import("exceljs")).default;
}
/** Saves rows as an .xlsx or .csv file. */
export async function download(title, values, ext) {
  let content;
  if (ext === "xlsx") {
    let E = await excel(),
      book = new E.Workbook(),
      sheet = book.addWorksheet(title.slice(0, 31));
    sheet.addRows(values);
    sheet.columns.forEach((c) => (c.width = 26));
    sheet.getRow(1).font = { bold: true };
    content = await book.xlsx.writeBuffer();
  } else
    content =
      "\uFEFF" +
      values
        .map((row) =>
          row
            .map(
              (x) =>
                '"' +
                String(x ?? "")
                  .replace(/^[=+@-]/, "'$&")
                  .replaceAll('"', '""') +
                '"',
            )
            .join(";"),
        )
        .join("\r\n");
  let a = document.createElement("a");
  a.href = URL.createObjectURL(new Blob([content]));
  a.download = title + "." + ext;
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 3000);
}
