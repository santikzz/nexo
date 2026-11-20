import { useState } from "react";

import type { Sheet } from "@/components/documents/office-files";
import { cn } from "@/lib/utils";

// read-only grid of an xlsx file: column letters, row numbers and one tab per
// visible sheet, like the spreadsheet apps people already know.
export function SheetPreview({ sheets }: { sheets: Sheet[] }) {
  const [active, setActive] = useState(0);
  const sheet = sheets[active] ?? sheets[0];

  return (
    <div className="flex min-h-0 flex-1 flex-col bg-background">
      {sheet.rows.length === 0 ? (
        <p className="flex flex-1 items-center justify-center bg-muted text-sm text-muted-foreground">
          {t("documents:sheet_empty")}
        </p>
      ) : (
        // contain-size keeps the grid from growing the page, so it scrolls in place
        <div className="min-h-0 flex-1 overflow-auto contain-size">
          <table className="border-separate border-spacing-0 text-[13px]">
            <thead>
              <tr>
                <th className="sticky top-0 left-0 z-20 h-7 min-w-10 border-r border-b bg-muted" />
                {sheet.columns.map((column) => (
                  <th
                    key={column}
                    className="sticky top-0 z-10 h-7 min-w-24 border-r border-b bg-muted px-2 text-center text-[11px] font-semibold text-muted-foreground"
                  >
                    {column}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {sheet.rows.map((row, index) => (
                <tr key={index}>
                  <th className="sticky left-0 z-10 h-7 border-r border-b bg-muted px-2 text-right text-[11px] font-semibold text-muted-foreground tabular-nums">
                    {index + 1}
                  </th>
                  {row.map((cell, column) => (
                    <td
                      key={column}
                      title={cell.text}
                      className={cn(
                        "h-7 max-w-80 truncate border-r border-b px-2 whitespace-nowrap",
                        cell.numeric && "text-right tabular-nums",
                      )}
                    >
                      {cell.text}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {(sheets.length > 1 || sheet.truncated) && (
        <div className="flex min-h-10 flex-wrap items-center gap-1 border-t px-2 py-1">
          {sheets.length > 1 &&
            sheets.map((item, index) => (
              <button
                key={item.name}
                type="button"
                aria-pressed={index === active}
                onClick={() => setActive(index)}
                className={cn(
                  "h-8 rounded-md px-3 text-sm",
                  index === active
                    ? "bg-accent font-medium text-foreground"
                    : "text-muted-foreground hover:bg-muted",
                )}
              >
                {item.name}
              </button>
            ))}
          {sheet.truncated && (
            <span className="ml-auto px-2 text-xs text-muted-foreground">
              {t("documents:sheet_truncated")}
            </span>
          )}
        </div>
      )}
    </div>
  );
}
