# Kế Hoạch Giao Diện Mobile

## Trạng Thái

Đã triển khai bước đầu cho màn hình nhỏ hơn `768px`.

## Những Gì Đã Làm

- Chuyển bàn chơi từ layout 3 cột sang 1 màn hình chính trên mobile.
- Hai panel bên trái/phải được chuyển thành bottom sheet:
  - `Người chơi`
  - `Thông tin`
- Thêm toolbar mobile phía trên bàn chơi để mở nhanh các sheet và xem điểm ván hiện tại.
- Header mobile gọn hơn, tên người chơi và nút lưu tên nằm trên một hàng riêng.
- Bài trên tay chuyển sang scroll ngang, không xòe quạt trên mobile để tránh tràn màn hình.
- Ao cá giữ 2 hàng, thu nhỏ card và cho scroll ngang.
- Nọc được thu nhỏ và đặt sát khu ao cá, vẫn giữ trạng thái nổi bật khi cần bốc.
- Modal bài đã ăn và preview ăn bài có kích thước phù hợp hơn trên mobile.

## Cần Kiểm Tra Thủ Công

- Viewport `390x844`.
- Viewport `430x932`.
- Viewport `768x1024`.
- Bấm mở/đóng bottom sheet khi đang chọn bài.
- Bốc nọc khi toolbar, thông báo và ao cá cùng hiển thị.
- Xem toàn bộ bài đã ăn của đối phương trên modal mobile.

## Hướng Cải Thiện Tiếp

- Thêm tab thật trong sheet `Thông tin` để tách `Bài đã ăn` và `Lịch sử`.
- Tối ưu lại vị trí nọc theo số lượng bài trong ao.
- Thêm gesture kéo xuống để đóng bottom sheet.
