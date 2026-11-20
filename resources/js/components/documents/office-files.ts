import { renderAsync } from "docx-preview";
import { Workbook, ValueType, type Cell } from "exceljs";

// heavy office parsers. file-preview.tsx imports this module on demand, so the
// libraries only load when someone opens a docx or xlsx file.

const MAX_ROWS = 1000;
const MAX_COLUMNS = 100;

export interface SheetCell {
  text: string;
  numeric: boolean;
}

export interface Sheet {
  name: string;
  columns: string[];
  rows: SheetCell[][];
  truncated: boolean;
}

export async function readSheets(data: ArrayBuffer): Promise<Sheet[]> {
  const workbook = new Workbook();
  await workbook.xlsx.load(data);

  return workbook.worksheets
    .filter((sheet) => sheet.state === "visible")
    .map((sheet) => {
      const columnCount = Math.min(sheet.columnCount, MAX_COLUMNS);
      const rowCount = Math.min(sheet.rowCount, MAX_ROWS);
      const columns = Array.from(
        { length: columnCount },
        (_, index) => sheet.getColumn(index + 1).letter,
      );
      const rows = Array.from({ length: rowCount }, (_, index) => {
        const row = sheet.getRow(index + 1);
        return columns.map((_, column) => toSheetCell(row.getCell(column + 1)));
      });

      return {
        name: sheet.name,
        columns,
        rows,
        truncated: sheet.rowCount > MAX_ROWS || sheet.columnCount > MAX_COLUMNS,
      };
    });
}

function toSheetCell(cell: Cell): SheetCell {
  // a merged range keeps its value in the top-left cell only, like excel shows it
  if (cell.isMerged && cell.master.address !== cell.address) {
    return { text: "", numeric: false };
  }

  if (cell.value instanceof Date) {
    return { text: cell.value.toLocaleDateString(), numeric: true };
  }

  // excel shows 15 significant digits, so 15.700000000000001 reads as 15.7
  if (cell.effectiveType === ValueType.Number) {
    const number = Number(cell.text);
    const text = Number.isFinite(number)
      ? String(Number(number.toPrecision(15)))
      : cell.text;
    return { text, numeric: true };
  }

  return { text: cell.text, numeric: false };
}

// renders a docx into a sandboxed iframe (no allow-scripts). docx-preview copies
// link targets as written and can embed raw html chunks, so the file never
// renders into the app document itself.
export async function renderDocx(
  frame: HTMLIFrameElement,
  data: ArrayBuffer,
): Promise<void> {
  const doc = frame.contentDocument;

  if (!doc) {
    throw new Error("preview frame is not ready");
  }

  await renderAsync(data, doc.body, doc.head, {
    renderAltChunks: false,
    useBase64URL: true,
  });

  // the frame cannot see the app's css variables, so copy the theme colors in
  const theme = getComputedStyle(document.documentElement);
  const style = doc.createElement("style");
  style.textContent = `
    :root { color-scheme: ${theme.colorScheme}; }
    body { margin: 0; background: ${theme.getPropertyValue("--muted")}; }
    .docx-wrapper { background: transparent; padding: 24px; }
    .docx-wrapper > section.docx { box-shadow: none; outline: 1px solid ${theme.getPropertyValue("--border")}; margin-bottom: 24px; }
  `;
  doc.head.append(style);

  // web links open in a new tab instead of replacing the preview
  doc
    .querySelectorAll<HTMLAnchorElement>('a[href^="http" i]')
    .forEach((link) => {
      link.target = "_blank";
      link.rel = "noopener noreferrer";
    });
}
