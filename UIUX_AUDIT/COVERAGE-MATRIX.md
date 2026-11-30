# UI/UX Coverage Matrix

Legend: `✔` run/inspected, `STATIC` source-based, `MANUAL` requires credentials or device.

| Template / flow | 280 | 320 | 360 | 390 | 430 | 600–1024 | 1280–1920 | Dark | Keyboard / SR |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Home + global shell | STATIC | MANUAL | MANUAL | ✔ | MANUAL | STATIC | ✔ | MANUAL | STATIC |
| Properties / projects listings | STATIC | MANUAL | MANUAL | STATIC | MANUAL | STATIC | STATIC | STATIC | STATIC |
| Property / project detail | STATIC | MANUAL | MANUAL | ✔ | MANUAL | STATIC | STATIC | STATIC | STATIC |
| Services + service detail | STATIC | STATIC | STATIC | STATIC | STATIC | STATIC | STATIC | STATIC | STATIC |
| Contact form | STATIC | MANUAL | MANUAL | STATIC | STATIC | STATIC | STATIC | STATIC | MANUAL |
| Broker / affiliate flows | STATIC | MANUAL | MANUAL | ✔ | MANUAL | STATIC | STATIC | STATIC | MANUAL |
| Admin / CMS | n/a without credentials | n/a | n/a | n/a | n/a | n/a | n/a | n/a | MANUAL |
| Mobile menu + bottom nav | STATIC | MANUAL | MANUAL | ✔ | MANUAL | n/a | n/a | STATIC | STATIC |

Required widths not directly browser-run in this pass are explicitly marked `STATIC`/`MANUAL`, not claimed as passed. Auth/admin coverage requires test credentials.
