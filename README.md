# Game Câu Cá 52 Lá

Web game bài Câu Cá viết bằng PHP, SQLite và Tailwind CSS. Dự án hiện có luồng demo tạo bàn, vào bàn, chơi nhiều ván trong cùng một bàn, sẵn sàng/bắt đầu theo lượt, Kinh Bài tự động, tính điểm tích lũy và lưu lịch sử từng ván.

## Luật Chơi Đang Hỗ Trợ

Game dùng bộ bài Tây 52 lá.

| Số người | Bài trên tay | Ao cá ban đầu | Điểm chuẩn |
| --- | ---: | ---: | ---: |
| 2 | 10 lá/người | 6 lá + 6 lá | 110 |
| 3 | 7 lá/người | 5 lá + 5 lá | 70 |
| 4 | 5 lá/người | 6 lá + 6 lá | 55 |

Quy tắc ăn bài:

- A ăn 9
- 2 ăn 8
- 3 ăn 7
- 4 ăn 6
- 5 ăn 5
- 10/J/Q/K ăn cùng hạng

Tính điểm:

- A đỏ: 20 điểm
- A đen: 5 điểm trong ván 2 hoặc 4 người
- 9 đỏ: 10 điểm
- 10/J/Q/K đỏ: 10 điểm
- 2-8 đỏ: điểm theo số trên lá
- Các lá đen khác: 0 điểm

Khi nọc hết, bài còn lại trong ao được tính cho người Kinh Bài. Người Kinh Bài là người đi sau cùng trong thứ tự của ván đó, không phải người đi đầu. Sau mỗi ván, quyền bắt đầu xoay sang người kế tiếp; ví dụ ván 1 người chơi 1 đi đầu thì người cuối cùng Kinh Bài, ván 2 người chơi 2 đi đầu thì người đứng trước người chơi 2 Kinh Bài.

Nếu người chơi đánh một lá có thể ăn bài trên ao, hệ thống tự chọn lá ăn có điểm cao nhất để tránh bị sót bài. Trên UI, các lá có thể ăn được sẽ được highlight, lá tốt nhất được highlight nổi bật hơn.

## Chạy Dự Án

Yêu cầu:

- PHP 8.0 trở lên
- Extension `pdo_sqlite`

Khởi tạo hoặc nâng cấp database:

```bash
php migration/setup_db.php
```

Chạy server:

```bash
php -S 127.0.0.1:8000 -t public
```

Mở trình duyệt tại:

```text
http://127.0.0.1:8000
```

## Cách Test Nhanh

1. Mở `http://127.0.0.1:8000`.
2. Bấm `Tạo phòng mới`.
3. Copy ID phòng và mở tab ẩn danh để vào cùng phòng.
4. Tất cả người chơi bấm `Sẵn sàng`.
5. Người có quyền bắt đầu ván bấm `Bắt đầu`.
6. Chọn một lá trên tay, bấm lại lá đó để đánh; nếu có thể ăn, server tự ưu tiên lá nhiều điểm nhất. Cũng có thể bấm vào một lá trên ao để chỉ định mục tiêu.
7. Sau khi đánh bài, bấm vào nọc để bốc bài.

Ứng dụng demo tự tạo session người chơi trong trình duyệt. Tên mặc định được lưu trong `localStorage`.

## API Chính

- `login`
- `check_session`
- `create_game`
- `join_game`
- `set_ready`
- `start_game`
- `get_state`
- `play_turn`
- `draw_card`
- `update_username`
- `get_ui_config`
- `get_game_history`
- `get_all_history`
- `get_user_history`
- `get_user_stats`
- `cleanup_games`

## Trạng Thái Hiện Tại

Đã hoàn thành:

- Chia bài đúng theo số người chơi.
- Tự động gán vị trí khi vào phòng.
- Ràng buộc database cho vị trí và người chơi.
- Kinh Bài và gán bài ao còn lại khi hết ván.
- Tính điểm kết thúc ván, cộng điểm tích lũy và lưu lịch sử theo bàn.
- Bàn chơi nhiều ván liên tiếp, không thoát khỏi bàn sau khi hết ván.
- Sẵn sàng/bắt đầu theo lượt, xoay vòng người bắt đầu để công bằng.
- UI hiện bài đã ăn của tất cả người chơi, lịch sử bàn, thông báo chung, lá mới bốc và lá Kinh Bài.
- Hiệu ứng preview hai lá vừa ăn cho toàn bộ người xem, thời lượng cấu hình trong `config.conf`.
- Endpoint cleanup ván cũ đã kết thúc.

Cần làm tiếp:

- Đổi cơ chế polling sang realtime/WebSocket.
- Bổ sung test tự động cho scoring và game flow.
- Triển khai layout responsive cho màn hình điện thoại theo kế hoạch trong `MOBILE_UI_PLAN.md`.
