# TeleCampaign UI Port Specification for Telesender

## 1. Muc tieu

Chuyen giao dien Telesender sang ngon ngu thiet ke cua TeleCampaign voi muc do tuong dong cao nhat co the, bao gom:

- Bo cuc tong the, sidebar, sticky header va chieu rong noi dung.
- Bang mau, typography, radius, border, shadow va cap do surface.
- Kich thuoc, khoang cach va mat do thong tin.
- Mau component: button, input, select, badge, card, panel, table, list row, modal, toast va empty state.
- Bo cuc rieng cho tung trang desktop va mobile.

Day la mot ban port giao dien, khong phai port framework. Telesender van giu PHP MVC, HTML render phia server va JavaScript hien tai.

## 2. Nguon tham chieu

Nguon chinh:

- `Tele/artifacts/telecampaign/src/components/layout/AppLayout.tsx`
- `Tele/artifacts/telecampaign/src/index.css`
- `Tele/artifacts/telecampaign/src/pages/dashboard.tsx`
- `Tele/artifacts/telecampaign/src/pages/accounts.tsx`
- `Tele/artifacts/telecampaign/src/pages/groups.tsx`
- `Tele/artifacts/telecampaign/src/pages/templates.tsx`
- `Tele/artifacts/telecampaign/src/pages/campaigns.tsx`
- `Tele/artifacts/telecampaign/src/pages/logs.tsx`
- Cac trang `admin-*.tsx` cho khu vuc super admin.

Nguon dich:

- `tele_sender/views/layouts/app.php`
- `tele_sender/views/**/*.php`
- `tele_sender/public/assets/app.css`
- `tele_sender/public/assets/*.js`

## 3. Ket luan tong quan

### 3.1. TeleCampaign dang dung ngon ngu gi

TeleCampaign la giao dien SaaS admin sang, ro rang va it hieu ung trang tri:

- Nen trang xam rat nhat `#f4f7fb` / `#f3f6f8`.
- Sidebar trang, border xam nhat, rong co dinh `280px`.
- Header trang mo `95%`, sticky, cao toi thieu `72px`.
- Noi dung toi da `1440px`, can giua.
- Cac trang tap trung nhu Templates/Campaigns rong `900px`, Accounts rong `1000px`.
- Panel nen trang, border `#eef2f6`, shadow rat nhe.
- Chu chinh xanh den `#0f172a`; chu phu `#475569`, `#64748b`, `#94a3b8`.
- Primary navy `#1a2b88`; mot so hanh dong Telegram dung `#2aabee`.
- Radius lon nhung be mat phang: panel `24px`, card noi bo `16px`, control `12px`.
- Font chu chu yeu nam trong khoang `10-15px`; heading trang tren header la `19px`.
- Khoang cach du rong de tho, nhung tung dong du lieu van gon va co cau truc.
- Icons la Lucide, net mong va dong nhat.

### 3.2. Telesender hien khac o dau

Telesender hien co ba lop giao dien chong len nhau:

1. CSS nen ban dau.
2. Lop `Linear-inspired visual system` dung glass, gradient, glow va backdrop blur.
3. Lop compact override duoc them sau de giam kich thuoc.

He qua:

- Mot component co the nhan gia tri tu nhieu khu vuc CSS khac nhau.
- Mau tim `#5e6ad2` va nen toi dang chi phoi giao dien, khac hoan toan TeleCampaign.
- Ambient blobs, grid, noise, gradient chu va glass blur tao cam giac day hon.
- Sidebar co co che collapse desktop, trong khi TeleCampaign giu sidebar `280px` co dinh.
- Telesender dat page title trong noi dung; TeleCampaign dat title trong sticky header.
- Nhieu trang Telesender dung panel long card, card long meta-card.
- FontAwesome co trong luong thi giac day hon Lucide.
- Dark mode cua Telesender la mot he thong day du; TeleCampaign thuc te dang dung light palette cho ca `.dark`.

Do do, neu chi tiep tuc append override vao `app.css`, giao dien co the gan ve kich thuoc nhung khong the giong TeleCampaign mot cach sach va on dinh.

## 4. Muc do fidelity de xuat

Muc tieu trien khai: **Visual fidelity 90-95%**.

Co the giong gan nhu truc tiep:

- Kich thuoc sidebar/header/content.
- Bang mau va surface.
- Typography scale.
- Border, radius va shadow.
- Component form va list/table.
- Bo cuc cua Dashboard, Accounts, Groups, Templates, Schedules va Logs.

Khong nen sao che nguyen xi:

- React component va Tailwind class.
- Route, state management va API hooks.
- Cac component khong ton tai trong Telesender.
- Hanh vi campaign khac voi schedule job.

## 5. Design tokens dich

### 5.1. Typography

De giong nhat, thay font UI `Manrope` bang `Plus Jakarta Sans`. `JetBrains Mono` van co the giu cho ID, peer, cron va payload ky thuat.

```css
--font-sans: "Plus Jakarta Sans", system-ui, sans-serif;
--font-mono: "JetBrains Mono", ui-monospace, monospace;
```

Thang chu:

| Vai tro | Kich thuoc | Weight | Ghi chu |
|---|---:|---:|---|
| Header page title | 19px | 800 | Nam trong sticky header |
| Intro heading | 25px | 800 | Chi dung khi trang co PageIntro |
| Panel title | 15-17px | 800 | Tracking am nhe |
| Row title | 14px | 800 | Ten account/group/template |
| Body | 13-14px | 500-600 | Noi dung chinh |
| Supporting text | 11-12px | 500-700 | Metadata |
| Eyebrow/label | 10-11px | 800 | Uppercase, tracking rong |
| Badge | 10px | 800 | Uppercase khi la status |

### 5.2. Bang mau

```css
--tc-page: #f4f7fb;
--tc-page-soft: #f3f6f8;
--tc-surface: #ffffff;
--tc-surface-soft: #f8fafc;
--tc-surface-muted: #fbfcfe;
--tc-line: #eef2f6;
--tc-line-strong: #dbe2ea;

--tc-ink: #0f172a;
--tc-ink-soft: #334155;
--tc-text: #475569;
--tc-muted: #64748b;
--tc-faint: #94a3b8;

--tc-primary: #1a2b88;
--tc-primary-hover: #152473;
--tc-primary-alt: #1d3bb8;
--tc-telegram: #2aabee;
--tc-telegram-hover: #1c93d4;

--tc-success: #059669;
--tc-success-bg: #eaf8f1;
--tc-warning: #d97706;
--tc-warning-bg: #fffbeb;
--tc-danger: #e11d48;
--tc-danger-bg: #fff1f2;
--tc-info: #2563eb;
--tc-info-bg: #eff6ff;
```

### 5.3. Radius va shadow

| Thanh phan | Radius | Shadow |
|---|---:|---|
| Page panel | 24px | `0 1px 3px rgba(15,23,42,.05)` |
| Record card | 16px | Nhe, tang khi hover |
| Button/input | 12px | Khong glow |
| Badge/chip | 999px | Khong shadow |
| Modal | 24px | Shadow lon nhung trung tinh |

Khong dung:

- Gradient tren card thong thuong.
- Backdrop blur cho card noi dung.
- Glow tim.
- Gradient text.
- Animated ambient blob/grid/noise.
- Border sang kieu glass inset.

### 5.4. Spacing

TeleCampaign chu yeu dung boi so 4:

```text
4, 8, 12, 16, 20, 24, 32px
```

Quy uoc dich:

| Vi tri | Desktop | Mobile |
|---|---:|---:|
| Main horizontal padding | 32px | 16px |
| Main vertical padding | 32px | 20px |
| Section gap | 24-32px | 20-24px |
| Panel header/body | 20-24px | 16px |
| List row | 16-20px | 14-16px |
| Form field gap | 20px | 16px |
| Inline controls gap | 6-12px | 8px |

### 5.5. Controls

| Control | Kich thuoc |
|---|---:|
| Header primary button | 40px |
| Standard button | 40-44px |
| Icon action | 40x40px |
| Input/select | 44px |
| Compact filter chip | 32-36px |
| Sidebar nav row | Khoang 46px |

TeleCampaign khong thuc su “nho tat ca”. Cam giac gon den tu hierarchy ro, card it long nhau va cac dong du lieu dung grid dung muc dich.

## 6. Application shell

### 6.1. Sidebar

Port theo TeleCampaign:

- Fixed ben trai, rong `280px`, cao `100dvh`.
- Nen trang, border phai `#eef2f6`.
- Brand row padding ngang `16px`, doc `20px`.
- Logo `40x40px`.
- Nav container padding `16px`, gap `6px`.
- Nav item padding `14px 16px`, radius `12px`, font `14px/800`.
- Active: nen `#eef2fa`, chu/icon `#1a2b88`.
- Inactive: `#475569`, hover `#f8fafc`.

Dieu chinh cho Telesender:

- Giu cac menu va phan quyen hien tai.
- Footer sidebar hien user/subscription theo style language card cua TeleCampaign.
- Bo che do collapse desktop de giong nhat. Mobile van la drawer.
- Doi FontAwesome sang bo SVG net mong theo Lucide cho cac icon xuat hien tren shell va action chinh.

### 6.2. Header

- Sticky `top: 0`, z-index cao hon noi dung.
- Cao toi thieu `72px`.
- Nen `rgba(255,255,255,.95)` va blur nhe.
- Border duoi `#eef2f6`.
- Title `19px/800`.
- Page actions nam phia phai, cao `40px`.

Telesender hien co `.topbar` ben trong tung view. Khi port:

- Chuyen title va primary action vao mot page-header contract.
- Co the dung bien duoc view khai bao truoc khi render layout, hoac giu markup view nhung style thanh mot sticky header dong bo.
- Khong duoc duplicate title tren desktop.

### 6.3. Main content

- Desktop: `padding: 32px`.
- Wrapper chung: `max-width: 1440px; margin: 0 auto`.
- Chieu rong theo trang:
  - Templates: `900px`.
  - Schedules/Campaigns: `900px` cho list/form tap trung.
  - Accounts: `1000px`.
  - Groups: khoang `1060px`.
  - Dashboard/Logs/Admin: toi da `1440px`.

## 7. Component specification

### 7.1. Panel

```text
background: white
border: 1px solid #eef2f6
radius: 24px
shadow: rat nhe
overflow: hidden khi chua list/table
```

Panel list khong can mot `.panel-body` mau khac. Header, row va footer pagination duoc chia bang border.

### 7.2. Buttons

- Primary: navy, text trang, weight 800.
- Telegram action: xanh Telegram.
- Secondary: trang, border `#cbd5e1`, text `#475569`.
- Destructive: `#ef4444` hoac `#e11d48`.
- Icon-only action: `40x40px`, radius `12px`.
- Hover thay mau/border nhe; khong translate len va khong glow.
- Active co the scale `0.98`.

### 7.3. Inputs

- Cao `44px`.
- Nen trang hoac `#f8fafc` cho search.
- Border `#dbe2ea`.
- Radius `12px`.
- Text `14px/600`.
- Focus primary border va ring `4px` voi opacity `10%`.
- Label `13px/700`, margin duoi `8-10px`.

### 7.4. Badges

- Pill nho, padding `4px 10px`.
- Font `10px/800`.
- Status nen pastel va chu dam.
- Nen kem dot `6px` cho allowed/blocked/active neu can.

### 7.5. Lists va tables

- Uu tien list row co `divide-y` thay vi moi row la mot floating card.
- Header table `12px/700`, nen `#fbfcfe`.
- Row text `13-14px`, padding doc `16px`.
- Action icon o cot cuoi.
- Mobile khong ep table thanh nhieu meta-card day; chuyen moi record thanh card co label nho va action footer.

### 7.6. Modal

- Overlay `rgba(15,23,42,.30)` va blur nhe.
- Standard width `512px`; wide `672px`.
- Max height `92dvh`.
- Radius `24px`, nen trang.
- Header padding `24px 24-32px`.
- Body padding `24-32px`.
- Modal title `19px/800`.
- Form body gap `20px`.
- Footer action co border top khi modal dai.

### 7.7. Empty/loading/error

- Empty state cao toi thieu `220px`.
- Icon box `64x64px`, nen `#f8fafc`, radius `24px`.
- Skeleton dung surface xam nhat, khong dung spinner lon neu list co the skeleton.
- Alert dung pastel surface theo semantic color.

## 8. Mapping tung trang

### 8.1. Dashboard

Tham chieu: `dashboard.tsx`.

Port:

- Metrics thanh grid 2/3/6 cot, card trang radius `24px`.
- Moi metric co icon box `48-56px`, value lon va label nho.
- Quick Send thanh banner gradient xanh navy cua TeleCampaign, thay floating button la entry phu tren desktop; floating launcher co the giu tren mobile.
- Hai khu vuc chinh: noi dung gan day va activity/log gan day.
- Super admin dashboard dung action tiles giong `admin-dashboard.tsx`.

### 8.2. Accounts

Tham chieu: `accounts.tsx`, width `1000px`.

Port:

- Moi account la horizontal card, icon Telegram gradient o trai.
- Ten, so dien thoai, username va status nam trong cung mot hierarchy.
- Safety state hien bang badge/pastel alert, khong dung status card long nhau.
- Actions o ben phai tren desktop, xuong footer tren mobile.
- Flow add/login/code/2FA giu nguyen JavaScript, chi thay modal shell va form presentation.

### 8.3. Groups

Tham chieu: `groups.tsx`, width khoang `1060px`.

Port:

- Toolbar gom search, account filter va status filter trong panel header.
- Record co title + status tren cung.
- Metadata 2 cot tren mobile, 4 cot tren desktop, border top nhe.
- Permission allowed/blocked dung status pill co dot.
- Edit/delete la icon action `40x40px`.
- Giu day du account, peer, topic, permission reason va checked time.

### 8.4. Labels

TeleCampaign khong co trang tuong ung truc tiep.

Dung mau Templates:

- List row, ten label o cot chinh.
- Mau label thanh swatch nho va badge.
- So template dang dung la metadata.
- Edit/delete icon actions.

### 8.5. Custom Emoji

Dung mau Accounts + Templates:

- Thu vien emoji la grid gon, khong dung glass card.
- Preview icon/emoji co khung `48-56px`.
- Name/slug/status dat cung cap.
- Import table theo panel/table cua TeleCampaign.
- Editor va import van giu modal rieng vi workflow phuc tap.

### 8.6. Templates

Tham chieu truc tiep: `templates.tsx`, width `900px`.

Port gan nhu 1:1:

- Intro: eyebrow, heading `25px`, subtitle `14px`.
- Panel search cao `44px`.
- Header grid: `Name | Parse mode | Actions`.
- Row padding `16px 20px`.
- Action xem/sua/xoa `40x40px`.
- Forward template dung badge `FORWARD`; text template dung `PLAIN`.
- Noi dung chi hien secondary preview tren mobile hoac trong preview modal, khong tao o preview lon tren moi row.
- Saved Messages flow giu nguyen nhung presentation theo modal TeleCampaign.

### 8.7. Schedules

Tham chieu: `campaigns.tsx`, width `900px`.

Telesender schedule co nhieu thong tin hon campaign, nen port theo hierarchy thay vi copy DOM:

- Search + status tabs/filter tren dau panel.
- Moi schedule la mot record card/list row co status, account, template va next run.
- Thong tin safety/queue chi mo rong khi can hoac hien thanh alert nho.
- Actions chinh: view/edit, send now, pause/resume, delete.
- Desktop co the dung list record thay cho table 7 cot de giong Campaigns hon.
- Schedule builder modal giu tat ca field, chia section theo card nen `#f8fafc`.
- Quick Send one-time schedule dung wizard rieng.

### 8.8. Logs

Tham chieu truc tiep: `logs.tsx`.

Port:

- Dau trang co 4 metric: success, warning, failure, review/guarded.
- Filter tabs dang pill co count.
- Moi log la mot accordion row, icon status ben trai.
- Dong tom tat chua title, status, message, time, account va destination.
- Technical response, error va metadata chi hien khi expand.
- Cach nay gon hon card log 2 cot hien tai va rat sat TeleCampaign.

### 8.9. Notifications

Tham chieu: `admin-notifications.tsx` va notice list tren Dashboard.

- Notification thanh list row/card trang.
- Unread dung background tint rat nhe va dot.
- Category/status badge pastel.
- Detail mo modal hoac accordion.

### 8.10. Super admin

Mapping:

| Telesender | TeleCampaign reference |
|---|---|
| Dashboard super admin | `admin-dashboard.tsx` |
| Admin con | `admin-users.tsx` |
| Han su dung | `admin-license-keys.tsx` + users table |
| Cau hinh he thong | `admin-system-settings.tsx` |
| Giam sat an toan | `admin-operations.tsx` + log metrics |
| Hoi thoai Telegram | `admin-user-support.tsx` voi bo cuc master-detail |

Super admin nen co cung shell, nhung co nav section rieng va notification bell tren header.

### 8.11. Auth va expired

- Bo ambient blob/noise.
- Nen `#f4f7fb`, card trang width khoang `440-480px`.
- Logo, heading, field va button theo component chung.
- Expired state dung warning panel pastel, khong dung glow.

## 9. Responsive contract

### Desktop `>= 1024px`

- Sidebar fixed `280px`.
- Main co `padding-left: 280px`.
- Sticky header `72px`.
- Noi dung theo max-width tung trang.

### Tablet `640-1023px`

- Sidebar thanh drawer.
- Header co menu button.
- Main padding `24px`.
- Grid 4 cot ve 2 cot.
- Actions co the wrap nhung control khong stretch bat thuong.

### Mobile `< 640px`

- Main padding `16px`.
- Header title van `19px`.
- Primary header action co the la icon-only neu label qua dai.
- List/table thanh record card.
- Moi target touch toi thieu `40px`, uu tien `44px` cho primary action.
- Modal full width tru `16px` moi ben, max height `92dvh`.
- Khong co horizontal overflow o `390px` va `360px`.

## 10. Kien truc CSS de trien khai an toan

Khong tiep tuc them mot khoi override lon vao cuoi `app.css`.

De xuat:

1. Tao `public/assets/telecampaign-theme.css`.
2. Them class `tc-theme` vao `<body>`.
3. Scope token va primitive moi duoi `.tc-theme` trong giai doan dau.
4. Load file moi sau `app.css`.
5. Chuyen tung page sang contract component moi.
6. Sau khi tat ca trang da port va test xong, xoa cac khoi visual cu khong con dung trong `app.css`.

Nhom class de xuat:

```text
.tc-shell
.tc-sidebar
.tc-header
.tc-page
.tc-page--narrow / --medium / --wide
.tc-page-intro
.tc-panel
.tc-panel-head
.tc-toolbar
.tc-record-list
.tc-record-row
.tc-button / --primary / --secondary / --danger / --icon
.tc-input / .tc-select / .tc-textarea
.tc-badge
.tc-modal
.tc-empty
.tc-alert
```

Co the map class cu sang token moi trong luc chuyen doi de giam so luong markup phai sua mot lan.

## 11. Cac rang buoc khong duoc pha

- Khong doi route, method, CSRF field hay name cua form.
- Khong xoa hoac doi nghia cac `data-*` hook.
- Khong thay ID ma JavaScript dang query.
- Khong thay response HTML fragment contract cua AJAX refresh.
- Khong thay logic modal, loading, confirm va toast neu chua co test thay the.
- Khong goi Telegram that trong UI test.
- Khong sua migration/database chi de phuc vu giao dien.
- Khong xoa dark mode ngay lap tuc. Trong giai doan port, light mode la reference chinh; dark mode duoc suy dien sau bang cung hierarchy.

## 12. Thu tu trien khai

### Phase 1 - Foundation

- Font, tokens, body background.
- Sidebar, header, main wrapper.
- Button, input, badge, panel, modal, toast.
- Light mode dat fidelity truoc.

### Phase 2 - Core user pages

- Dashboard.
- Accounts.
- Groups.
- Templates.
- Labels va Custom Emoji.

### Phase 3 - Operational pages

- Schedules.
- Logs.
- Notifications.
- Quick Send wizard.

### Phase 4 - Super admin

- Admin dashboard/users/subscriptions.
- Settings/safety.
- Telegram inbox.

### Phase 5 - Cleanup va dark mode

- Loai bo visual CSS cu khong con dung.
- Hoan thien dark palette dua tren cung component hierarchy.
- Accessibility, focus state va reduced motion.

## 13. Chien luoc test

Sau moi phase:

- PHP lint toan bo `app`, `views`, `database`, `tests`.
- JavaScript syntax check.
- Cac smoke test hien co.
- `git diff --check`.
- Kiem tra UI voi du lieu gia local, xoa ngay sau khi test.

Viewport bat buoc:

```text
1440x900
1280x720
1024x768
768x1024
390x844
360x800
```

Checklist hanh vi:

- Sidebar desktop/mobile.
- Tat ca filter va pagination.
- Create/edit/delete modal.
- AJAX refresh region.
- Account login/code/2FA flow khong gui neu chi test presentation.
- Group import va permission status.
- Template editor, emoji va Saved Messages.
- Schedule builder, send-now confirm va safety guard.
- Quick Send 3 buoc.
- Toast, error, empty va loading state.
- Super admin role visibility.

## 14. Tieu chi chap nhan

Ban port duoc xem la dat khi:

- Nhin tong the co the nhan ra ngay la cung design system voi TeleCampaign.
- Sidebar `280px`, sticky header `72px`, content widths va spacing dung specification.
- Bang mau chinh khong con purple/glass/ambient trong light mode.
- Typography dung Plus Jakarta Sans va dung scale.
- Cac list chinh dung row/divider thay cho nested floating cards.
- Panel, modal, control va status co cung radius/border/shadow voi reference.
- Khong co horizontal overflow tai cac viewport bat buoc.
- Khong mat bat ky action, field, safety state hay data hook nao.
- Tat ca smoke test va syntax check dat.

## 15. Quyet dinh de xuat truoc khi code

De dat muc tieu "giong TeleCampaign nhat co the", ban trien khai nen mac dinh theo cac quyet dinh sau:

1. Dung Plus Jakarta Sans cho UI, JetBrains Mono cho du lieu ky thuat.
2. Light mode la giao dien chuan va phai giong reference truoc.
3. Giu dark mode nhung thiet ke lai sau khi light mode hoan tat.
4. Bo ambient effects, glass surfaces va purple accent.
5. Dung navy `#1a2b88` lam primary; xanh Telegram chi cho account/Telegram-specific action.
6. Thay icon shell/action chinh bang Lucide-style SVG.
7. Port layout va component foundation truoc, khong sua tung trang bang override rieng le.
8. Chuyen Schedules va Logs tu bang/card day sang record list co the mo rong.

Day la huong co fidelity cao nhat va cung la huong it no CSS nhat ve lau dai.
