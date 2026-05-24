# Quy tắc dự án Game Câu Cá

Tài liệu này ghi lại các quy tắc cần tuân thủ khi phát triển, sửa lỗi và deploy dự án.

## 1. Quy tắc tăng `app_version`

File cấu hình: `config.conf`

```ini
[app]
app_version = x.y
```

Bắt buộc tăng `app_version` trước khi deploy nếu có thay đổi liên quan đến phía client:

- Sửa file JavaScript trong `public/js/`.
- Sửa file CSS trong `public/css/`.
- Sửa `public/index.php` có ảnh hưởng đến HTML, script, style hoặc PWA.
- Thêm/sửa/xóa ảnh bài trong `public/images/cards/` hoặc `public/images/cards-svg/`.
- Sửa manifest hoặc service worker của PWA.
- Thay đổi UI, animation, toast, layout mobile/desktop.

Mục đích: ép trình duyệt, PWA và Cloudflare tải lại asset mới thông qua query string `?v=app_version`.

Ví dụ:

```ini
app_version = 2.8
```

Sau khi sửa JS/CSS/SVG, tăng thành:

```ini
app_version = 2.9
```

Nếu thay đổi lớn hơn hoặc deploy nhiều tính năng cùng lúc, có thể tăng theo nhóm:

```ini
app_version = 3.0
```

Không cần tăng `app_version` nếu chỉ sửa tài liệu `.md`, comment code không ảnh hưởng runtime, hoặc thay đổi backend thuần PHP không làm thay đổi asset phía client.

## 2. Quy tắc cập nhật kế hoạch

- Các thay đổi thuộc danh sách `Update_Fix.md` phải được note lại trong `UPDATE_FIX_PLAN.md`.
- Khi hoàn thành một hạng mục, đổi checklist từ `[ ]` sang `[x]`.
- Ghi lại:
  - File đã sửa.
  - Cách kiểm tra.
  - Ghi chú logic quan trọng.
  - Commit liên quan nếu đã commit.

## 3. Quy tắc kiểm tra trước khi commit

Nếu có sửa PHP:

```powershell
php -l path\to\file.php
```

Nếu có sửa JavaScript:

```powershell
node --check public\js\file.js
```

Nếu có sửa UI:

- Kiểm tra desktop.
- Kiểm tra mobile viewport.
- Kiểm tra console trình duyệt không có lỗi.
- Kiểm tra ít nhất một luồng chơi cơ bản: vào bàn, sẵn sàng, bắt đầu, đánh bài, bốc bài.

## 4. Quy tắc UI

- Ưu tiên tiếng Việt có dấu.
- Không hiển thị thông báo cũ gây hiểu nhầm sau khi bàn đổi trạng thái.
- Nút thao tác phải phản ánh đúng trạng thái thật của game.
- Với thao tác có xử lý server lâu, dùng overlay loading riêng cho người thao tác, không dùng toast chung.
- Toast dùng để thông báo sự kiện chung cho toàn bàn.

## 5. Quy tắc logic game

- Logic quan trọng phải được chặn ở backend, không chỉ chặn ở UI.
- Người không đúng lượt không được đánh hoặc bốc bài dù gọi API trực tiếp.
- Người không phải người đi đầu không được bấm bắt đầu.
- Người đi đầu không cần bấm sẵn sàng.
- Chỉ cho bốc bài khi game đang chơi và người chơi đang ở trạng thái cần bốc.

## 6. Quy tắc git

- Trước khi commit, kiểm tra `git status`.
- Không revert file người dùng đang sửa nếu không được yêu cầu rõ.
- Commit message nên ngắn gọn, nêu đúng nhóm thay đổi.
- Sau khi push, kiểm tra lại host nếu thay đổi có liên quan cache client.
