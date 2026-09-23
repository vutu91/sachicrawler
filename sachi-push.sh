#!/bin/bash

# Hàm này sẽ LUÔN được gọi khi script kết thúc (dù thành công hay lỗi)
function pause_before_close() {
    echo ""
    read -p "Nhấn [Enter] để đóng cửa sổ..."
}
trap pause_before_close EXIT

# Dừng kịch bản ngay nếu có lỗi nghiêm trọng (giúp bạn thấy lỗi ngay tại bước nào)
set -e

echo "📦 Đang gom hàng và commit..."
git add .
# Thêm || true để nếu không có code mới, git commit báo lỗi thì script vẫn KHÔNG bị văng
git commit -m "Update: $(date '+%Y-%m-%d %H:%M:%S')" || true

echo "🔥 Đẩy code lên GitHub..."
git push

echo "✅ Xong xuôi!"