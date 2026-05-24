# Kế hoạch triển khai PWA cho Game Câu Cá

## Mục tiêu

Biến ứng dụng web hiện tại thành PWA có thể cài lên:

- Mobile iOS: thêm vào màn hình chính qua Safari.
- Mobile Android: cài như app qua Chrome/Edge.
- PC: cài như desktop app qua Chrome/Edge.

PWA cần giữ trải nghiệm game realtime/polling hiện tại, đồng thời cải thiện tốc độ tải, cache asset, và khả năng mở như một app độc lập.

---

## 1. Cấu hình Web App Manifest

Tạo file:

```text
public/manifest.webmanifest
```

Nội dung cần có:

- `name`: Game Câu Cá
- `short_name`: Câu Cá
- `description`: Game Câu Cá 52 lá
- `start_url`: `/`
- `scope`: `/`
- `display`: `standalone`
- `orientation`: `portrait`
- `theme_color`: màu header hiện tại
- `background_color`: màu nền app hiện tại
- `icons`: nhiều kích thước icon

Icon đề xuất:

```text
public/images/pwa/icon-192.png
public/images/pwa/icon-512.png
public/images/pwa/maskable-192.png
public/images/pwa/maskable-512.png
```

Lưu ý:

- Android cần icon maskable để hiển thị đẹp.
- iOS không đọc manifest đầy đủ như Android, cần thêm thẻ Apple riêng trong `index.php`.

---

## 2. Cập nhật `index.php`

Thêm vào `<head>`:

```html
<link rel="manifest" href="manifest.webmanifest?v=APP_VERSION">
<meta name="theme-color" content="#0f172a">

<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Câu Cá">
<link rel="apple-touch-icon" href="images/pwa/icon-192.png?v=APP_VERSION">
```

Nên dùng `app_version` trong `config.conf` để gắn query string giống CSS/JS hiện tại.

---

## 3. Service Worker

Tạo file:

```text
public/service-worker.js
```

Service worker nên cache:

- `index.php` hoặc `/`
- `css/style.css?v=APP_VERSION`
- `js/game_core.js?v=APP_VERSION`
- `js/game_ui.js?v=APP_VERSION`
- SVG cards trong `images/cards-svg/`
- Icon PWA

Không nên cache cứng các API game:

- `api.php?action=get_state`
- `api.php?action=play_turn`
- `api.php?action=draw_card`
- `api.php?action=set_ready`
- `api.php?action=start_game`

Lý do: game cần state mới nhất, cache API có thể làm sai lượt chơi.

Chiến lược cache đề xuất:

- App shell/CSS/JS/card SVG: cache-first.
- API: network-only.
- HTML `/`: network-first, fallback cache nếu offline.

---

## 4. Đăng ký Service Worker

Tạo file:

```text
public/js/pwa.js
```

Nhiệm vụ:

- Kiểm tra browser hỗ trợ `serviceWorker`.
- Register `service-worker.js?v=APP_VERSION`.
- Có thể lắng nghe update để báo người dùng tải lại app.

Load trong `index.php`:

```html
<script src="js/pwa.js?v=APP_VERSION"></script>
```

---

## 5. Offline và trạng thái mất mạng

Game realtime không thể chơi chuẩn khi offline, nên offline mode chỉ nên:

- Hiển thị app shell.
- Hiển thị thông báo "Mất kết nối".
- Tạm dừng polling hoặc báo lỗi nhẹ.
- Không cho thao tác đánh/bốc bài khi không có mạng.

Cần bổ sung UI:

- Banner nhỏ hoặc toast khi `navigator.onLine === false`.
- Khi online trở lại, tự gọi `GameCore.syncState()`.

---

## 6. Install UX

Android/PC:

- Lắng nghe event `beforeinstallprompt`.
- Hiển thị nút "Cài ứng dụng" ở màn hình welcome hoặc trong menu.
- Không hiển thị nút này nếu app đã được cài.

iOS:

- Safari không hỗ trợ `beforeinstallprompt`.
- Nếu phát hiện iOS Safari, hiển thị hướng dẫn ngắn:
  - Bấm Share.
  - Chọn "Add to Home Screen".

Không nên hiển thị hướng dẫn này trong lúc đang chơi, chỉ nên đặt ở màn hình welcome hoặc phần cài đặt.

---

## 7. iOS Safe Area và Standalone Mode

Khi chạy standalone trên iPhone, cần kiểm tra:

- Header không bị che bởi notch/status bar.
- Bottom hand không bị che bởi home indicator.
- Các bottom sheet mobile vẫn dùng được.

CSS nên dùng:

```css
padding-top: env(safe-area-inset-top);
padding-bottom: env(safe-area-inset-bottom);
```

Các khu vực cần kiểm tra:

- `.app-header`
- `.table-stage`
- `#my-hand-container`
- `.side-panel`

---

## 8. Cache Versioning

Hiện app đã có:

```ini
[app]
app_version = 2.1
```

PWA nên dùng version này cho:

- CSS/JS query string.
- Manifest query string.
- Service worker cache name.

Ví dụ:

```js
const CACHE_NAME = 'cau-ca-v2.1';
```

Khi deploy:

1. Tăng `app_version`.
2. Deploy file mới.
3. Service worker mới sẽ tạo cache mới.
4. Xóa cache cũ trong event `activate`.

---

## 9. HTTPS

PWA bắt buộc cần HTTPS trên production, trừ localhost.

Cần kiểm tra hosting hiện tại:

- Có SSL hợp lệ không.
- Redirect HTTP sang HTTPS chưa.
- Service worker có register được không.

---

## 10. Kiểm thử

Android:

- Chrome mở site.
- Kiểm tra prompt cài app.
- Cài vào Home Screen.
- Mở standalone.
- Chơi thử tạo bàn, vào bàn, đánh bài, bốc bài.

iOS:

- Safari mở site.
- Add to Home Screen.
- Mở từ icon.
- Kiểm tra safe area, header, bottom hand, bottom sheet.

PC:

- Chrome/Edge mở site.
- Kiểm tra install icon trên thanh địa chỉ.
- Cài app.
- Mở standalone window.

DevTools:

- Lighthouse PWA audit.
- Application tab:
  - Manifest hợp lệ.
  - Service worker active.
  - Cache Storage đúng version.

---

## Thứ tự triển khai đề xuất

1. Tạo icon PWA.
2. Tạo `manifest.webmanifest`.
3. Thêm manifest/meta Apple vào `index.php`.
4. Tạo `service-worker.js`.
5. Tạo `js/pwa.js` và register service worker.
6. Thêm cache version theo `app_version`.
7. Thêm thông báo online/offline.
8. Thêm install button/hướng dẫn cài app.
9. Kiểm thử Android.
10. Kiểm thử iOS.
11. Kiểm thử PC.
12. Tối ưu các lỗi UI phát hiện trong standalone mode.

---

## Các điểm cần tránh

- Không cache response của API game theo kiểu cache-first.
- Không để app dùng state cũ khi mất mạng.
- Không thay đổi polling/game logic chỉ để phục vụ PWA.
- Không bật offline play nếu chưa có cơ chế đồng bộ state an toàn.
