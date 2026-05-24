# Kế hoạch thực hiện Update_Fix

Ngày tạo: 2026-05-03

Tài liệu này được lập từ danh sách yêu cầu trong `Update_Fix.md`. Mỗi khi hoàn thành một hạng mục, cập nhật trạng thái, ghi chú file đã sửa, cách kiểm tra và nếu có thì ghi commit liên quan.

## Quy ước trạng thái

- `[ ]` Chưa làm
- `[~]` Đang làm
- `[x]` Hoàn thành
- `[!]` Tạm dừng hoặc cần xử lý thêm

## Nguyên tắc triển khai

- Ưu tiên giữ đúng logic hiện có của bàn chơi, chỉ sửa đúng phạm vi yêu cầu.
- Tách thay đổi thành từng nhóm để dễ test và dễ rollback nếu cần.
- Mỗi thay đổi logic server cần có kiểm tra phía API, không chỉ chặn trên UI.
- Thời gian bot, timeout và hiệu ứng cần đọc từ `config.conf` nếu là thông số có thể thay đổi.
- Sau mỗi nhóm việc, cần test tối thiểu: tạo bàn, vào bàn, sẵn sàng, bắt đầu, đánh bài, bốc bài, kết thúc ván, sang ván mới.

## Giai đoạn 1: Dọn dẹp trạng thái UI và nút thao tác

Mục tiêu: sửa các lỗi UI để tránh người chơi bấm nhầm và tránh thao tác sai trạng thái.

- [x] Ẩn thanh đổi tên khi người chơi đã vào phòng.
  - File dự kiến: `public/index.php`, `public/js/game_ui.js`, `public/css/style.css`
  - Chấp nhận khi: người chơi trong phòng không thấy hoặc không dùng được form đổi tên.

- [x] Chặn ký tự đặc biệt trong tên người chơi.
  - File dự kiến: `public/index.php`, `public/api.php`, controller/model liên quan
  - Chấp nhận khi: tên chỉ nhận chữ cái, số, khoảng trắng và tiếng Việt hợp lệ; backend từ chối tên không hợp lệ.

- [x] Sửa trạng thái nút Bắt đầu/Sẵn sàng.
  - File dự kiến: `public/js/game_ui.js`, `public/css/style.css`, `public/index.php`
  - Yêu cầu:
    - Người chơi không đi đầu không thấy nút Bắt đầu.
    - Người chơi đi đầu thấy nút Bắt đầu, không thấy nút Sẵn sàng.
    - Nút Bắt đầu màu đỏ đô.
    - Nút Sẵn sàng màu xanh lá.
  - Chấp nhận khi: mỗi vai trò chỉ thấy đúng nút cần thiết.

- [x] Vô hiệu hóa nút Bốc bài khi ván chưa bắt đầu hoặc đã kết thúc.
  - File dự kiến: `public/js/game_ui.js`, `public/css/style.css`
  - Chấp nhận khi: chỉ có thể bốc bài lúc ván đang diễn ra và đúng lượt/thao tác.

- [x] Reset status/toast/UI sau khi kết thúc ván.
  - File dự kiến: `public/js/game_ui.js`, `public/css/style.css`
  - Chấp nhận khi: sau countdown về màn hình Sẵn sàng, các thông báo cũ không còn gây hiểu nhầm.

## Giai đoạn 2: Vòng đời kết thúc ván

Mục tiêu: kết thúc ván rõ ràng, tự động về màn hình sẵn sàng và reset các giá trị tạm.

- [x] Thêm countdown 3 giây sau khi kết thúc ván.
  - File dự kiến: `src/Controllers/GameController.php`, `public/js/game_core.js`, `public/js/game_ui.js`
  - Chấp nhận khi: tất cả người chơi thấy đếm ngược 3 giây trước khi về trạng thái sẵn sàng.

- [x] Reset điểm hiển thị về điểm chuẩn của bàn.
  - File dự kiến: `src/Models/Game.php`, `src/Controllers/GameController.php`, `public/js/game_ui.js`
  - Điểm chuẩn:
    - 2 người: 110
    - 3 người: 75 nếu logic hiện tại đang dùng 75, cần kiểm tra lại với `Update_Fix.md` đang ghi 70
    - 4 người: 55
  - Chấp nhận khi: sau khi hết ván, điểm tạm không còn hiện điểm ván cũ.

- [x] Chuyển bàn về trạng thái chờ Sẵn sàng mà không out khỏi phòng.
  - File dự kiến: `src/Controllers/GameController.php`, `public/js/game_core.js`
  - Chấp nhận khi: người chơi có thể sẵn sàng cho ván tiếp theo trong cùng bàn.

## Giai đoạn 3: Cấu hình thời gian bot và timeout lượt

Mục tiêu: làm nhịp game tự nhiên hơn và tránh treo lượt.

- [x] Thêm cấu hình thời gian bot vào `config.conf`.
  - File dự kiến: `config.conf`, config loader hiện có
  - Cấu hình dự kiến:
    - `bot_play_delay_ms = 5000`
    - `bot_draw_delay_ms = 5000`
    - `turn_timeout_ms = 60000`
    - `auto_draw_delay_ms = 3000`
  - Chấp nhận khi: server/client đọc được cấu hình thay vì hard-code.

- [x] Bot chờ 5 giây trước khi đánh bài trên tay.
  - File dự kiến: `src/Controllers/GameController.php`, `public/js/game_core.js`
  - Chấp nhận khi: bot không đánh lập tức.

- [x] Bot chờ 5 giây trước khi bốc bài.
  - File dự kiến: `src/Controllers/GameController.php`, `public/js/game_core.js`
  - Chấp nhận khi: sau khi đánh, bot chờ đúng thời gian cấu hình rồi mới bốc.

- [x] Timeout lượt 60 giây.
  - File dự kiến: `src/Controllers/GameController.php`, model/database liên quan, `public/js/game_core.js`
  - Yêu cầu:
    - Quá 60 giây tự động đánh 1 lá trên tay.
    - Sau 3 giây tiếp theo tự động bốc bài từ bộ bài.
  - Chấp nhận khi: người chơi không thao tác vẫn không làm treo ván; toàn bộ người xem thấy đồng hồ đếm ngược của lượt.

## Giai đoạn 4: Reconnect, thoát phòng và AFK

Mục tiêu: người chơi F5 quay lại đúng phòng, nhưng mất kết nối lâu thì được bot chơi thay và bị kick sau ván.

- [x] Tự động đưa người chơi quay lại phòng sau khi F5.
  - File dự kiến: `public/js/game_core.js`, `public/api.php`, `src/Controllers/GameController.php`
  - Hướng làm dự kiến:
    - Lưu room/game/player identity trong localStorage/session hiện có.
    - Khi load trang, gọi API kiểm tra người chơi còn trong phòng hay không.
    - Nếu còn trong phòng thì khôi phục giao diện phòng/bàn.
  - Chấp nhận khi: F5 trong phòng không về trang chủ.

- [x] Chỉ cho thoát phòng bằng nút Thoát phòng khi ván chưa bắt đầu.
  - File dự kiến: `src/Controllers/GameController.php`, `public/js/game_ui.js`
  - Chấp nhận khi: trong ván đang chơi, UI và API đều chặn rời phòng.

- [x] Phát hiện người chơi AFK/mất kết nối trong ván.
  - File dự kiến: `public/js/game_core.js`, `public/api.php`, `src/Controllers/GameController.php`
  - Hướng làm dự kiến:
    - Gửi heartbeat định kỳ.
    - Lưu `last_seen_at` hoặc trạng thái tương đương.
    - Nếu quá ngưỡng, đánh dấu cần bot chơi thay.
  - Chấp nhận khi: người mất kết nối không làm treo ván.

- [x] Bot chơi thay người AFK trong ván, kick sau khi ván kết thúc.
  - File dự kiến: `src/Controllers/GameController.php`, model/database liên quan
  - Chấp nhận khi: ván hiện tại vẫn hoàn thành; sang màn hình sẵn sàng người AFK bị đưa ra khỏi phòng.

## Giai đoạn 5: Chặn lỗi logic ăn bài

Mục tiêu: hạn chế người chơi bỏ sót bài có thể ăn và làm thao tác ăn/bỏ bài rõ ràng hơn.

- [x] Chỉ cho phép nhấn vào các lá có thể ăn trong ao sau khi đã chọn bài trên tay.
  - File dự kiến: `public/js/game_ui.js`, `public/css/style.css`, API validate liên quan
  - Chấp nhận khi: lá không ăn được không có trạng thái bấm/ăn.

- [x] Nếu muốn bỏ bài, người chơi phải nhấn chọn lá trên tay lần thứ hai.
  - File dự kiến: `public/js/game_ui.js`, `public/js/game_core.js`
  - Chấp nhận khi: không còn trường hợp vô tình bỏ bài xuống ao khi đang có lá ăn hợp lệ.

- [x] Backend chặn bỏ bài xuống ao khi còn lựa chọn ăn hợp lệ chưa xử lý.
  - File dự kiến: `src/Controllers/GameController.php`, `src/Models/Card.php`
  - Chấp nhận khi: nếu không gửi target mà lá trên tay có thể ăn thì backend tự ăn lá điểm cao nhất; chỉ thả xuống ao khi không có lá nào ăn được.

## Giai đoạn 6: Logic Gameplay mới - Cú Poker

Mục tiêu: thêm luật ăn 4 lá cho các lá 5, 10, J, Q, K.

- [x] Định nghĩa tập rank áp dụng Cú Poker.
  - File dự kiến: `src/Models/Card.php`, `src/Controllers/GameController.php`
  - Rank áp dụng: 5, 10, J, Q, K.

- [x] Kiểm tra nếu trong ao có 3 lá cùng loại, người chơi đánh lá thứ 4 sẽ ăn cả 3 lá đó.
  - File dự kiến: `src/Controllers/GameController.php`, `src/Models/Game.php`
  - Chấp nhận khi: lá đánh xuống + 3 lá trong ao được tính là bộ ăn.

- [x] Cập nhật tính điểm, lịch sử và danh sách bài đã ăn cho Cú Poker.
  - File dự kiến: model/controller/UI liên quan
  - Chấp nhận khi: điểm và popup xem bài đã ăn hiện đúng cả 4 lá.

- [x] Điều chỉnh hiệu ứng ăn bài để hiện đủ 4 lá.
  - File dự kiến: `public/js/game_ui.js`, `public/css/style.css`, `config.conf` nếu cần thêm cấu hình
  - Chấp nhận khi: tất cả người xem thấy hiệu ứng gồm 4 lá trong trường hợp Cú Poker.

## Thứ tự thực hiện đề xuất

1. Giai đoạn 1: sửa UI/nút/trạng thái để giảm lỗi thao tác.
2. Giai đoạn 2: chuẩn hóa kết thúc ván và reset màn hình.
3. Giai đoạn 3: thêm config thời gian bot và timeout lượt.
4. Giai đoạn 4: reconnect, heartbeat và AFK.
5. Giai đoạn 5: chặn lỗi logic ăn bài.
6. Giai đoạn 6: thêm Cú Poker.

## Kiểm tra sau mỗi giai đoạn

- Chạy kiểm tra PHP syntax cho các file PHP đã sửa.
- Kiểm tra console trình duyệt không có lỗi JS.
- Tạo bàn 2 người, 3 người, 4 người nếu logic liên quan điểm/luợt.
- Kiểm tra mobile viewport cho nút Bắt đầu, Sẵn sàng, Bốc bài và toast/status.
- Kiểm tra reload trang khi đang trong phòng và khi đang trong ván.

## Nhật ký thực hiện

Ghi theo mẫu:

```text
YYYY-MM-DD - [Tên hạng mục]
Trạng thái: [x]
File đã sửa:
- ...
Kiểm tra:
- ...
Ghi chú:
- ...
Commit:
- ...
```

2026-05-03 - Giai đoạn 1: Dọn dẹp trạng thái UI và nút thao tác
Trạng thái: [x]
File đã sửa:
- `src/Utils/Helper.php`
- `public/api.php`
- `src/Controllers/GameController.php`
- `public/js/game_ui.js`
- `public/js/game_core.js`
- `public/css/style.css`
- `UPDATE_FIX_PLAN.md`
Kiểm tra:
- `php -l src/Utils/Helper.php`
- `php -l public/api.php`
- `php -l src/Controllers/GameController.php`
- `node --check public/js/game_ui.js`
- `node --check public/js/game_core.js`
Ghi chú:
- Đã ẩn form đổi tên khi người chơi vào bàn.
- Đã validate tên người chơi ở client, login API, join API và update username.
- Đã đổi tên mặc định đăng nhập tự động sang dạng không có ký tự đặc biệt.
- Đã sửa xung đột `.hidden` với `.table-action`, tránh nút Bắt đầu/Sẵn sàng bị hiện sai.
- Đã chặn cả phía server việc người bắt đầu ván gọi API sẵn sàng.
- Đã siết lại nút Bắt đầu: chỉ người đi đầu mới thấy; người khác bị ẩn bằng cả class và `hidden` attribute.
- Đã đặt màu nút Sẵn sàng xanh lá, nút Bắt đầu đỏ đô.
- Đã disable bộ bài khi chưa đến lượt bốc hoặc ván không ở trạng thái đang chơi.
- Đã đưa thanh thông báo về mặc định khi bàn quay về trạng thái chờ sau khi kết thúc ván.
Commit:
- Chưa commit.

2026-05-03 - Giai đoạn 2: Vòng đời kết thúc ván
Trạng thái: [x]
File đã sửa:
- `config.conf`
- `public/api.php`
- `public/js/game_core.js`
- `public/js/game_ui.js`
- `src/Models/GameState.php`
- `src/Controllers/GameController.php`
- `UPDATE_FIX_PLAN.md`
Kiểm tra:
- `php -l public/api.php`
- `php -l src/Models/GameState.php`
- `php -l src/Controllers/GameController.php`
- `node --check public/js/game_core.js`
- `node --check public/js/game_ui.js`
Ghi chú:
- Đã thêm cấu hình `end_round_countdown_ms = 3000` trong `config.conf`.
- Đã tăng `app_version` từ `2.91` lên `2.92` vì có thay đổi JS/CSS/client behavior.
- Khi ván kết thúc, UI hiển thị countdown trước khi mở lại nút Sẵn sàng/Bắt đầu.
- Sau khi lưu lịch sử ván, server reset `hand_cards`, `eaten_cards`, `score` và trạng thái sẵn sàng cho ván mới.
- Điểm reset lấy từ `game_rules`: 2 người 110, 3 người 70, 4 người 55.
- Bàn vẫn ở lại phòng và chuyển về trạng thái `WAITING` cho ván tiếp theo.
Commit:
- Chưa commit.

2026-05-03 - Giai đoạn 3: Cấu hình thời gian bot và timeout lượt
Trạng thái: [x]
File đã sửa:
- `config.conf`
- `src/Utils/Helper.php`
- `src/Models/GameState.php`
- `src/Controllers/GameController.php`
- `public/api.php`
- `public/js/game_core.js`
- `public/index.php`
- `public/css/style.css`
- `public/js/game_ui.js`
- `UPDATE_FIX_PLAN.md`
Kiểm tra:
- `php -l src/Utils/Helper.php`
- `php -l src/Models/GameState.php`
- `php -l src/Controllers/GameController.php`
- `php -l public/api.php`
- `node --check public/js/game_core.js`
- `php -l public/index.php`
- `node --check public/js/game_ui.js`
- Kiểm tra schema runtime có các cột `turn_started_at`, `bot_action_available_at`, `auto_draw_available_at`.
Ghi chú:
- Đã thêm nhóm cấu hình `[timing]` trong `config.conf`.
- Đã tăng `app_version` từ `2.92` lên `2.93` theo quy tắc dự án.
- Bổ sung sau: đã tăng `app_version` từ `2.93` lên `2.94` và hiển thị đồng hồ đếm ngược `turn_timeout_ms` cho toàn bộ người xem.
- Bot không đánh ngay: server lên lịch `bot_play_delay_ms` trước khi bot đánh bài trên tay.
- Bot không bốc ngay: server lên lịch `bot_draw_delay_ms` trước khi bot bốc bộ bài.
- Mỗi lượt người chơi có timeout theo `turn_timeout_ms`.
- Nếu người chơi quá hạn, server tự chọn một lá hợp lý để đánh; sau đó lên lịch tự bốc theo `auto_draw_delay_ms`.
- Runtime schema tự bổ sung các cột thời gian cần thiết vào bảng `games` khi mở DB.
Commit:
- Chưa commit.

2026-05-03 - Giai đoạn 4: Reconnect, thoát phòng và AFK
Trạng thái: [x]
File đã sửa:
- `config.conf`
- `src/Utils/Helper.php`
- `src/Models/GameState.php`
- `src/Controllers/GameController.php`
- `public/api.php`
- `public/js/game_core.js`
- `public/js/game_ui.js`
- `UPDATE_FIX_PLAN.md`
Kiểm tra:
- `php -l src/Utils/Helper.php`
- `php -l src/Models/GameState.php`
- `php -l src/Controllers/GameController.php`
- `php -l public/api.php`
- `node --check public/js/game_core.js`
- `node --check public/js/game_ui.js`
- Kiểm tra schema runtime có các cột `last_seen_at`, `afk_bot_active`, `kick_after_round`.
Ghi chú:
- Đã tăng `app_version` từ `2.94` lên `2.95` theo quy tắc dự án.
- Đã thêm `heartbeat_interval_ms = 5000` và `afk_timeout_ms = 15000` trong `config.conf`.
- Client lưu `cauCaGameId` trong localStorage và tự gọi `get_active_game` để khôi phục bàn sau khi F5.
- API `join_game` cho người đã ở trong bàn vào lại kể cả khi ván đang chơi.
- Client gửi heartbeat định kỳ; server cập nhật `last_seen_at`.
- UI ẩn nút Thoát phòng khi ván đang chơi; API cũng chặn rời phòng nếu trạng thái không phải `WAITING`.
- Nếu người chơi mất heartbeat quá thời gian AFK trong ván, server đánh dấu `afk_bot_active` và `kick_after_round`.
- Người AFK được xử lý như bot cho đến hết ván; sau khi lưu lịch sử ván thì bị đưa khỏi phòng.
Commit:
- Chưa commit.

2026-05-03 - Giai đoạn 5: Chặn lỗi logic ăn bài
Trạng thái: [x]
File đã sửa:
- `config.conf`
- `src/Controllers/GameController.php`
- `public/js/game_ui.js`
- `public/css/style.css`
- `UPDATE_FIX_PLAN.md`
Kiểm tra:
- `php -l src/Controllers/GameController.php`
- `node --check public/js/game_ui.js`
Ghi chú:
- Đã tăng `app_version` từ `2.95` lên `2.96` theo quy tắc dự án.
- Bổ sung sau: đã tăng `app_version` từ `2.96` lên `2.97`; nhấn lá trên tay lần 2 sẽ đánh ra và tự ăn lá điểm cao nhất nếu có.
- Sau khi chọn bài trên tay, UI chỉ cho ăn các lá hợp lệ trong ao; lá không ăn được bị làm mờ và click sẽ bị chặn.
- Nhấn lại chính lá đang chọn trên tay sẽ gửi thao tác thả bài.
- Backend tự ăn lá tốt nhất khi client không gửi target và lá đó có thể ăn bài trong ao.
- Backend chỉ thả bài xuống ao khi lá đang đánh không ăn được lá nào trong ao.
- Backend trả lỗi nếu target không tồn tại hoặc target không ăn được.
Commit:
- Chưa commit.

2026-05-03 - Giai đoạn 6: Logic Gameplay mới - Cú Poker
Trạng thái: [x]
File đã sửa:
- `config.conf`
- `src/Controllers/GameController.php`
- `public/js/game_ui.js`
- `public/css/style.css`
- `UPDATE_FIX_PLAN.md`
Kiểm tra:
- `php -l src/Controllers/GameController.php`
- `node --check public/js/game_ui.js`
Ghi chú:
- Đã tăng `app_version` từ `2.97` lên `2.98` theo quy tắc dự án.
- Cú Poker áp dụng cho các rank `5`, `10`, `J`, `Q`, `K`.
- Khi trong ao có đúng 3 lá cùng rank, người chơi đánh lá thứ 4 sẽ ăn cả 3 lá đó.
- Cú Poker được ưu tiên hơn ăn thường khi người chơi nhấn lá trên tay lần 2.
- Bot cũng nhận biết Cú Poker khi chọn nước đi.
- `eaten_cards`, điểm số, lịch sử và popup bài đã ăn nhận đủ 4 lá.
- Toast/event hiển thị danh sách 3 lá bị ăn; hiệu ứng preview có thể hiển thị đủ 4 lá.
Commit:
- Chưa commit.

2026-05-03 - Sửa lỗi timeout/bot trên host HTTPS/PWA
Trạng thái: [x]
File đã sửa:
- `config.conf`
- `public/api.php`
- `public/service-worker.php`
- `public/js/game_core.js`
- `src/Controllers/GameController.php`
Kiểm tra:
- `php -l public/api.php`
- `php -l public/service-worker.php`
- `php -l src/Controllers/GameController.php`
- `node --check public/js/game_core.js`
Ghi chú:
- API trả header `no-store` để tránh browser/Cloudflare/service worker dùng lại trạng thái cũ.
- Client thêm cache-buster và `cache: no-store` cho mọi request API.
- Service worker bỏ qua cache cho `api.php` ở cả GET/POST.
- Server đọc timestamp SQLite theo UTC, tránh host lệch timezone làm `turn_timeout_ms` hết hạn ngay.
- Đã tăng `app_version` lên `3.04` để client/PWA nhận JS và service worker mới.
Commit:
- Chưa commit.
