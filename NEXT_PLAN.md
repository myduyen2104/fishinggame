# Kế hoạch nâng cấp game Câu Cá PHP

## Trạng thái hiện tại

Các nhóm đã hoàn thành:

- [x] Đổi điểm chuẩn 3 người từ `75` sang `70`.
- [x] Chuẩn hóa chủ phòng, thêm `owner_user_id`.
- [x] Thêm chức năng kích người chơi khỏi bàn.
- [x] Thêm chức năng người chơi rời bàn, chuyển chủ phòng, xóa bàn trống.
- [x] Thêm bot, bot chiếm slot như người chơi thật và tự đánh khi đến lượt.
- [x] Sửa SVG lá bài, dùng ảnh SVG làm mặc định và fallback PNG khi cần.
- [x] Cải thiện UI mobile bằng bottom sheet cho các panel phụ.
- [x] Thêm hiệu ứng ăn bài, đánh bài xuống ao và bóc bài nọc.
- [x] Chuẩn hóa popup/thông báo, highlight tên người chơi và tên lá bài.
- [x] Đưa nút Sẵn sàng/Hủy sẵn sàng/Bắt đầu ra khu vực bàn chơi.
- [x] Cập nhật logic người bắt đầu không cần bấm sẵn sàng; bot bắt đầu ván sẽ tự start khi đủ điều kiện.

Tạm hoãn:

- [ ] Chat trong bàn chơi.
- [ ] Thả icon/reaction và đồng bộ hiệu ứng cho người chơi khác.

---

Tổng cộng có các nhóm thay đổi chính dưới đây.

## 1. Thay đổi cách tính điểm 3 người

### Yêu cầu

- Khi chơi 3 người, điểm chuẩn đổi từ `75` thành `70`.
- Các chế độ khác giữ nguyên:
  - 2 người: `110`
  - 3 người: `70`
  - 4 người: `55`

### Cần sửa

- Backend: logic tính điểm trong game controller.
- Frontend: logic hiển thị điểm cộng/trừ trên giao diện.

---

## 2. Thêm chức năng kích người chơi

### Yêu cầu

- Chủ phòng là người tạo phòng.
- Chỉ chủ phòng mới được kích người chơi.
- Chỉ cho phép kích khi phòng chưa bắt đầu.
- Không cho chủ phòng tự kích chính mình.
- Sau khi kích, slot của người bị kích phải được giải phóng.

### Cần bổ sung

- Thêm cột `owner_user_id` vào bảng `games`.
- Khi tạo phòng, lưu `owner_user_id`.
- Thêm API `kick_player`.
- Frontend hiển thị nút **Kích** cạnh người chơi nếu user hiện tại là chủ phòng.

---

## 3. Xử lý người chơi thoát phòng

### Yêu cầu

- Khi người chơi thoát, phải xóa người đó khỏi danh sách người chơi trong phòng.
- Slot của người thoát phải được giải phóng.
- Số lượng người chơi phải cập nhật lại đúng.
- Nếu chủ phòng thoát:
  - Chuyển chủ phòng cho người còn lại.
- Nếu không còn ai trong phòng:
  - Xóa phòng.
- Nếu người đang trong lượt thoát:
  - Chuyển lượt hợp lệ cho người chơi còn lại.

### Cần bổ sung

- Thêm API `leave_game`.
- Thêm nút **Thoát phòng** trên giao diện bàn chơi.
- Khi reload state, nếu user hiện tại không còn trong phòng thì quay về màn hình chính.
- Có thể thêm `last_seen_at` để xử lý trường hợp người chơi đóng tab hoặc mất kết nối.

---

## 4. Thêm chức năng chơi với bot

### Yêu cầu

- Chủ phòng có thể thêm bot vào phòng.
- Bot chiếm slot như người chơi thật.
- Bot chỉ được thêm bởi chủ phòng.
- Bot có thể được thêm khi phòng chưa bắt đầu.
- Khi đến lượt bot, bot sẽ tự động đánh bài.
- Bot không cần tài khoản đăng nhập thật.

### Cần bổ sung

- Trong bảng `game_players`, thêm dấu hiệu phân biệt người thật và bot, ví dụ:
  - `is_bot`
  - `bot_name`
- Thêm API `add_bot`.
- Khi lấy trạng thái game, frontend hiển thị bot như một người chơi bình thường.
- Backend cần kiểm tra nếu đến lượt bot thì tự động xử lý nước đi.
- Bot ban đầu có thể đánh theo logic đơn giản:
  - Nếu có nước ăn được thì ăn.
  - Nếu không ăn được thì đánh lá bài đầu tiên hoặc lá bài ít giá trị.
- Nếu chủ phòng thoát, bot không được làm chủ phòng.
- Nếu chỉ còn bot trong phòng thì nên xóa phòng.

---

## 5. Cải thiện UI bàn chơi
### 5.1. Hiệu ứng đánh bài xuống ao và bóc bài nọc
#### Yêu cầu:
- Khi người chơi đánh bài xuống ao:
  - Lá bài di chuyển từ vị trí người chơi ra giữa ao.
  - Với người chơi khác, lá bài sẽ bay từ vị trí tương ứng của người đánh.
- Khi bóc bài nọc:
  - Lá bài được lật lên từ nọc.
  - Sau đó di chuyển ra giữa ao.

#### Cần làm:
- Thêm animation CSS/JS cho hành động:
  - `play_card`
  - `draw_card`
- Frontend cần biết:
  - Ai là người đánh.
  - Lá bài nào được đánh.
  - Vị trí người chơi trên bàn.
- Backend nên trả thêm thông tin hành động gần nhất, ví dụ:
```json
{
  "last_action": {
    "type": "play_card",
    "player_id": 1,
    "card": "2H"
  }
}
```
---

## 5.2. Cải thiện popup thông báo

### Yêu cầu:

* Popup thông báo cần đẹp và rõ hơn.
* Tên người chơi được đổi màu và in đậm.
* Tên lá bài được đổi màu và in đậm.
* Ví dụ:

Player 1 thả 2 cơ ăn tám rô

Hiển thị thành:

```html
<strong class="player-name">Player 1</strong>
thả
<strong class="card-name">2 cơ</strong>
ăn
<strong class="card-name">tám rô</strong>
```

### Cần làm:

* Chuẩn hóa hàm tạo thông báo.
* Không ghép chuỗi HTML trực tiếp lung tung.
* Tạo class CSS:
    * .player-name
    * .card-name
    * .game-toast
    * .game-popup
* Có thể phân loại màu theo:
    * Người chơi
    * Lá bài
    * Hành động ăn bài
    * Hành động thả bài
    * Hành động bóc bài

---

## 5.3. Đổi vị trí nút sẵn sàng, hủy sẵn sàng và bắt đầu

### Yêu cầu:

* Nút Sẵn sàng, Hủy sẵn sàng, Bắt đầu đưa ra vị trí bàn chơi.
* Người đi đầu tiên (ván đầu tiên sẽ là chủ phòng, ván thứ 2 sẽ đổi sang người tiếp theo, theo cơ chế xoay tua) không cần bấm sẵn sàng.
* Người đi đầu tiên chỉ thấy nút Bắt đầu khi tất cả người chơi còn lại đã sẵn sàng.
* Người chơi còn lại sẽ thấy:
    * Sẵn sàng
    * Hủy sẵn sàng
* Bot luôn được xem là đã sẵn sàng. Nếu bot là người đi đầu tiên thì người chơi bấm sẵn sàng cuối cùng cũng là nút bắt đầu. 

### Logic đề xuất:

#### Nếu là người đi đầu tiên (lưu ý ván đầu tiên chủ phòng là người đi trước):
  - Không hiện nút Sẵn sàng
  - Nếu tất cả người chơi thật còn lại đã sẵn sàng: hiện nút Bắt đầu
  - Nếu chưa đủ điều kiện: hiện trạng thái Chờ người chơi sẵn sàng
#### Nếu không phải người đi đầu tiên:
  - Nếu chưa sẵn sàng: hiện nút Sẵn sàng
  - Nếu đã sẵn sàng: hiện nút Hủy sẵn sàng
#### Nếu là bot:
  - Là người đi đầu tiên: tự động bắt đầu khi toàn bộ đã sẵn sàng
  - Là người đi thứ tự 2-3-4: tự động sẵn sàng.

---

# 6. Chức năng chat và thả icon

## 6.1. Chat trong bàn chơi

### Yêu cầu:

* Người chơi có thể chat với nhau trong phòng.
* Giao diện phải dùng tốt trên desktop và mobile.
* Chat nằm trong màn hình bàn chơi.
* Tin nhắn nên hiển thị:
    * Tên người gửi
    * Nội dung
    * Thời gian gửi

### Cần bổ sung database:

```sql
CREATE TABLE game_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    game_id INTEGER NOT NULL,
    user_id INTEGER,
    player_name TEXT NOT NULL,
    message TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
```

### Cần bổ sung API:

`send_message`
`get_messages`

### Giao diện đề xuất:

* Desktop:
    * Chat panel nằm bên phải bàn chơi.
* Mobile:
    * Chat dạng drawer/bottom sheet.
    * Có nút mở/đóng chat.
    * Không che khu vực đánh bài chính.

---

## 6.2. Thả icon cảm xúc

### Yêu cầu:

* Có các icon cơ bản:
    * Like
    * Dislike
    * Heart
    * Haha
    * Wow
    * Angry
* Người chơi bấm icon thì icon bay ra ngoài bàn chơi.
* Người chơi khác cũng thấy hiệu ứng icon đó.

### Cần bổ sung API:

`send_reaction`
`get_reactions`

Hoặc gộp vào cơ chế polling trạng thái game hiện tại.

### Payload đề xuất:

```json
{
  "game_id": 1,
  "user_id": 5,
  "reaction": "heart"
}
```

### Frontend xử lý:

Người chơi bấm icon
→ gửi reaction lên backend
→ các client khác nhận reaction mới
→ hiển thị icon bay từ vị trí người chơi ra giữa bàn
→ tự biến mất sau vài giây

### Cần lưu ý:

* Có thể không cần lưu reaction lâu dài.
* Chỉ cần lưu tạm trong database với thời gian ngắn.
* Nên có created_at để frontend chỉ lấy reaction mới.

### Bảng đề xuất:

```sql
CREATE TABLE game_reactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    game_id INTEGER NOT NULL,
    user_id INTEGER,
    player_name TEXT NOT NULL,
    reaction TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
```

---

# Thứ tự triển khai đề xuất

## Giai đoạn 1: Sửa logic nhỏ

1. [x] Đổi điểm chuẩn 3 người từ `75` sang `70`.

## Giai đoạn 2: Chuẩn hóa chủ phòng và người chơi

2. [x] Thêm `owner_user_id`.
3. [x] Cập nhật logic tạo phòng.
4. [x] Thêm API `leave_game`.
5. [x] Thêm logic chuyển chủ phòng.
6. [x] Thêm logic xóa phòng khi trống.

## Giai đoạn 3: Quản lý người chơi trong phòng

7. [x] Thêm API `kick_player`.
8. [x] Thêm nút **Kích** trên frontend.
9. [x] Thêm nút **Thoát phòng** trên frontend.
10. [x] Cập nhật lại slot khi có người rời phòng.

## Giai đoạn 4: Bot

11. [x] Thêm field nhận diện bot trong `game_players`.
12. [x] Thêm API `add_bot`.
13. [x] Hiển thị bot trên giao diện.
14. [x] Viết logic bot tự đánh khi đến lượt.
15. [x] Xử lý trường hợp chỉ còn bot hoặc chủ phòng thoát.

## Giai đoạn 5: Cải thiện UI

16. [x] Thêm animation đánh bài xuống ao.
17. [x] Thêm animation bóc bài nọc.
18. [x] Chuẩn hóa popup thông báo.
19. [x] Highlight tên người chơi và tên lá bài.
20. [x] Di chuyển nút sẵn sàng/hủy sẵn sàng/bắt đầu ra bàn chơi.
21. [x] Cập nhật logic người bắt đầu không cần sẵn sàng.

## Giai đoạn 6: Chat và icon

22. [ ] Thêm database chat.
23. [ ] Thêm API gửi/lấy tin nhắn.
24. [ ] Thêm UI chat desktop.
25. [ ] Thêm UI chat mobile.
26. [ ] Thêm reaction/icon.
27. [ ] Thêm hiệu ứng icon bay trên bàn chơi.
28. [ ] Đồng bộ reaction cho các người chơi khác.

---

# Ghi chú kỹ thuật

- Nên gom thay đổi 2, 3, 4 vào một nhóm nâng cấp tên là:

```text
Room Player Management
* Các API nên kiểm tra kỹ:
    * Người gọi có trong phòng không.
    * Người gọi có phải chủ phòng không.
    * Trạng thái phòng có cho phép thao tác không.
    * Slot sau khi người chơi/bot rời phòng có được giải phóng không.
* Với SQLite, nên dùng transaction khi:
    * Kích người chơi.
    * Rời phòng.
    * Chuyển chủ phòng.
    * Xóa phòng.
    * Bot tự đánh bài.
* Không nên để bot xử lý ở frontend. Logic bot nên nằm ở backend để tránh gian lận và dễ kiểm soát trạng thái game.
```
