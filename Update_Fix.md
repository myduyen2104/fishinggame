# Danh sách các yêu cầu cập nhật Logic Game

- **Kết thúc ván (End Game):** Khi kết thúc ván, đếm ngược 3 giây để quay về màn hình Sẵn sàng. Thực hiện xóa điểm (reset về mặc định 55/70/110), đưa các thông báo (status, toast) về mặc định và vô hiệu hóa (disable) nút bốc bài.
- **Trạng thái Nút Bắt đầu/Sẵn sàng:** Người chơi không đi đầu vẫn thấy nút Bắt đầu. Người chơi đi đầu thấy nút Bắt đầu, không thấy nút Sẵn sàng (giữ nguyên logic đúng này). Quy định màu sắc: Nút Bắt đầu màu đỏ đô, nút Sẵn sàng màu xanh lá (green).
- **Cấu hình thời gian Bot:** Xử lý thời gian chờ cho Bot để tránh đánh quá nhanh. Bot chờ 5 giây để đánh bài trên tay và 5 giây để bốc bài. Các thông số thời gian này phải có thể cài đặt được trong file `config.conf`.
- **Cơ chế kiểm tra sự hiện diện (Reconnect):** Kiểm tra nếu người chơi F5 trang web, hệ thống phải tự động đưa người chơi trở lại phòng thay vì về trang chủ. Người chơi chỉ có thể thoát phòng bằng nút "Thoát phòng" khi ván chưa bắt đầu.
- **Xử lý mất kết nối (AFK):** Trong ván game, nếu người chơi không phản hồi hoặc mất kết nối, hệ thống tự động dùng Bot đánh thay. Khi ván kết thúc, tự động kích (kick) người chơi đó ra khỏi phòng.
- **Thời gian lượt chơi (Turn Timeout):** Mỗi người chơi có 60 giây để đánh bài. Nếu quá 60 giây, hệ thống tự động đánh 1 lá bài trên tay xuống; sau 3 giây tiếp theo sẽ tự động bốc bài từ bộ bài.
- **Quản lý tên người chơi:** Ẩn thanh đổi tên khi người chơi đã vào phòng (không cho phép đổi tên). Tên người chơi không được phép chứa các ký tự đặc biệt.
- **Trạng thái nút Bốc bài:** Vô hiệu hóa (disable) nút bốc bài khi ván chưa bắt đầu hoặc đã kết thúc. Chỉ kích hoạt (enable) khi ván đang diễn ra.
- **Chặn lỗi logic ăn bài:** Chặn lỗi người chơi bỏ bài xuống ao khi chưa ăn lá bài hợp lệ. Chỉ cho phép nhấn vào các lá bài có thể ăn trong ao sau khi đã chọn bài trên tay. Nếu muốn bỏ bài, người chơi phải nhấn chọn lá bài trên tay lần thứ hai.
- **Logic Gameplay mới (Cú Poker):** Đối với các lá 5, 10, J, Q, K, nếu trong ao đã có 3 lá cùng loại, người chơi đánh lá thứ 4 xuống sẽ được ăn cả 3 lá đó. Cần điều chỉnh hiệu ứng hiển thị để thấy đủ 4 lá khi ăn bài.