# Bộ ảnh Spa Sen — 22/10/2026

Tạo bằng công cụ imagegen tích hợp, không dùng CLI/API key. Ảnh là minh họa ý tưởng/trải nghiệm; không đại diện cơ sở, sản phẩm hoặc kết quả điều trị thực tế. Không có đánh giá, giải thưởng, chứng chỉ hay ảnh trước/sau giả. Website ghi rõ tính minh họa ở hero, alt và footer. Ảnh quản trị tải lên vẫn được ưu tiên khi có `hinh_anh`.

Tệp cuối tại `public/images/spa/`: hero.webp (1600×900), facial.webp (1000×667), massage.webp (1000×563), hair-wash.webp (1000×563), ritual.webp (1000×667), skincare.webp (1000×667). WebP quality 83, tổng 562.976 bytes, không thêm dependency runtime. Bản bàn giao chỉ kèm ảnh đã dùng trong website; PNG nguồn và ảnh kiểm tra được giữ riêng trên máy người phát triển.

## Prompt set cuối

Hero:
> Use case: photorealistic-natural. Asset type: website hero photograph for Spa Sen, a Vietnamese spa concept. Primary request: refined tranquil spa interior, wide landscape composition, one beautifully made massage bed with ivory linen, pale limewash arch, warm oak and travertine, small ceramic bowl and foliage, muted sage fabrics, gentle daylight through gauzy curtains. Editorial architectural photography, realistic materials, calm understated luxury. The website places text in a separate column, so fill frame with the environment. Palette moss green, ivory, soft champagne. No people, no text, no logo, no watermark. This is illustrative concept photography, no business certifications or claims.

Facial:
> Use case: photorealistic-natural. Asset type: landscape spa website card photo for Spa Sen. close editorial photograph of a Vietnamese adult woman resting with eyes closed while a therapist's hands gently apply facial cream with a small brush, modest towel wrapping, no medical apparatus. Cohesive quiet editorial spa photography, realistic skin/material textures, soft window daylight, warm ivory, muted sage/moss and restrained champagne palette. Close intentional composition, understated Vietnamese spa aesthetic. No text, no watermarks, no logos, no before/after, no claims. Wide landscape photograph.

Bốn ảnh còn lại dùng khuôn:
> Use case: photorealistic-natural. Asset type: landscape spa website card photo for Spa Sen. {subject}. Cohesive quiet editorial spa photography, realistic textures, soft window daylight, warm ivory, muted sage/moss and restrained champagne palette. Close intentional composition, understated Vietnamese spa aesthetic. No text, no watermarks, no logos, no before/after, no claims. Wide landscape photograph.

Subjects:
- massage: editorial photograph of a fully clothed adult woman seated in a sage linen spa robe while a uniformed therapist gently massages her shoulders over the robe, professional wellness setting
- hair-wash: editorial photograph of a fully clothed adult Vietnamese woman resting with head at a ceramic salon wash basin while therapist hands gently wash her hair, ivory towels and sage furnishings
- ritual: editorial still life of an ivory towel neatly rolled beside a ceramic bowl, warm massage stones, botanical leaves and a glass oil bottle, on travertine, no labels
- skincare: editorial product still life of unbranded frosted glass skincare bottles and an open ceramic cream jar, leafy shadow, on ivory stone plinths, no labels

Một lần tạo ảnh massage ban đầu bị công cụ từ chối; ảnh cuối là massage vai qua áo choàng. Không có ảnh bị từ chối được tích hợp.

## Thiết kế và vận hành

Biến màu và thành phần tại resources/scss/_sen.scss. Public dùng Cambria/Times (hỗ trợ dấu tiếng Việt); quản trị dùng Segoe UI/system, không phụ thuộc font CDN. Icon SVG nội bộ. Không thêm thư viện hiệu ứng. Ảnh hero ưu tiên tải; các ảnh danh mục lazy loading, có width/height và alt. Chưa có tìm kiếm public ở backend nên không dựng bộ lọc giả; dịch vụ dùng liên kết nhảy đến nhóm.
