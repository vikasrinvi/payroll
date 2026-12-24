{{-- Styles of the payslip in a PDF (one or many on a sheet). Text is large so older employees can read it easily. --}}
<style>
        * { box-sizing: border-box; }
        body {
            background: #fff;
            color: #111;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 13px;
            line-height: 1.2;
            margin: 0;
            padding: 0;
        }
        .text-muted { color: #111; }
        .mt-3 { margin-top: 8px; }
        .keka-payslip {
            background: #fff;
            color: #111;
            font-size: 13px;
            margin: 0 auto;
            max-width: 960px;
            padding: 0;
        }
        /* Company name on one line, centred in the room left of the logo; the logo sits at the top right. */
        .keka-payslip-top {
            border-bottom: 1px solid #111;
            margin-bottom: 8px;
            min-height: 50px;
            padding: 0 125px 8px 0;
            position: relative;
        }
        .keka-top-side:first-child { display: none; }
        .keka-top-logo { line-height: 0; position: absolute; right: 0; top: 0; }
        .keka-payslip h2 {
            color: #111;
            font-size: 20px;
            font-weight: 400;
            letter-spacing: .02em;
            margin: 6px 0 0;
        }
        .keka-payslip h2 span {
            color: #000;
            font-weight: 800;
        }
        .keka-payslip-logo {
            max-height: 42px;
            max-width: 140px;
            object-fit: contain;
        }
        .keka-company { text-align: center; }
        .keka-company > strong,
        .keka-company > span {
            display: block;
        }
        .keka-company > strong {
            white-space: nowrap;
            font-size: 17px;
            margin-bottom: 2px;
            text-transform: uppercase;
            line-height: 1;
            margin-top: 0;
        }
        .keka-company > span { color: #111; }
        .keka-pair-name span { font-weight: 800; text-transform: uppercase; }
        /* Net payable: heading on the left like the other columns, the amount in the middle of the column. */
        .keka-net-panel { display: flex; flex-direction: column; text-align: center; }
        .keka-salary-panel.keka-net-panel h5 { white-space: nowrap; }
        .keka-net-center { margin: auto 0; }
        .keka-net-formula { font-size: 12.5px; margin-top: 2px; }
        .keka-net-amount { font-size: 15px; font-weight: 800; white-space: nowrap; }
        .keka-info-columns {
            border-bottom: 1px solid #d8d8d8;
            display: grid;
            /* The numbers / bank / attendance as wide as their longest line; the employee column takes the
               rest and a long name or designation wraps, so the 4 columns always fit the page (a long PF No.). */
            grid-template-columns: minmax(0, 1fr) max-content max-content max-content;
            column-gap: 0;
            justify-content: space-between;
            margin-bottom: 10px;
            padding-bottom: 7px;
        }
        .keka-info-col { padding-right: 10px; }
        .keka-info-col + .keka-info-col { border-left: 1px solid #ddd; padding-left: 10px; }
        /* A long bank name or designation goes on to a second line, at a space, rather than making the slip
           wider than the page (which shrank the whole slip when printed). Numbers never break. */
        .keka-info-col .keka-pair span { white-space: normal; overflow-wrap: break-word; }
        .keka-pair { display: flex; gap: 14px; justify-content: space-between; line-height: 1.55; }
        .keka-pair label { color: #111; font-size: 12px; white-space: nowrap; }
        .keka-pair span { color: #111; font-size: 12.5px; font-weight: 600; text-align: right; white-space: nowrap; }
        .keka-section-title {
            border-bottom: 1px solid #111;
            color: #111;
            font-size: 15px;
            font-weight: 700;
            margin-bottom: 8px;
            margin-top: 0;
            padding-bottom: 5px;
        }
        .keka-salary-columns {
            display: grid;
            gap: 10px;
            /* Salary as wide as it needs up to a third, Net as wide as it needs (its heading on one line);
               Earnings and Contributions share the rest. Long names wrap at spaces. */
            grid-template-columns: fit-content(34%) minmax(0, 1fr) minmax(0, 1fr) max-content;
            margin-bottom: 10px;
        }
        .keka-salary-panel + .keka-salary-panel {
            border-left: 1px solid #ddd;
            padding-left: 10px;
        }
        .keka-salary-panel h5 {
            color: #111;
            font-size: 13px;
            font-weight: 800;
            margin: 7px 0 4px;
            white-space: nowrap;
        }
        .keka-line {
            align-items: baseline;
            display: flex;
            line-height: 1.25;
            gap: 8px;
            justify-content: space-between;
        }
        /* A long name (Conveyance Allowance, Total Contributions) goes on to a second line in a narrow column;
           the amount always keeps its own room, so the two never run into each other. */
        .keka-line span { min-width: 0; overflow-wrap: break-word; white-space: normal; }
        .keka-line strong {
            flex-shrink: 0;
            font-weight: 700;
            white-space: nowrap;
        }
        .keka-line small {
            color: #111;
            font-size: 11px;
        }
        .keka-total span,
        .keka-total strong {
            font-weight: 800;
        }
        .keka-net-box {
            background: #f7f7fa;
            border-bottom: 1px solid #111;
            border-top: 1px solid #111;
            margin: 10px 0 6px;
            padding: 7px 10px;
        }
        .keka-net-box .keka-line {
            font-size: 14px;
        }
        .keka-net-words { font-size: 14px; text-align: center; }
        .keka-system-note { margin-top: 4px; font-size: 9px; color: #666;}
    </style>
