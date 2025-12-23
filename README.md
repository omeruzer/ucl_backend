# Şampiyonlar Ligi Simülasyonu - Backend API

Laravel tabanlı Şampiyonlar Ligi turnuva simülasyon sistemi. 32 takımın katıldığı, grup aşaması ve eleme turlarından oluşan tam otomatik turnuva yönetimi.

## 📋 İçindekiler

- [Gereksinimler](#gereksinimler)
- [Kurulum](#kurulum)
- [Veritabanı Yapısı](#veritabanı-yapısı)
- [API Endpoints](#api-endpoints)
- [Servisler](#servisler)
- [Özellikler](#özellikler)
- [Algoritma ve Mantık](#algoritma-ve-mantık)

## 🔧 Gereksinimler

- PHP >= 8.1
- Composer
- MySQL >= 5.7 / PostgreSQL >= 10
- Laravel 10.x

## 📦 Kurulum

### 1. Projeyi Klonlayın
```bash
git clone <repository-url>
cd ucl_backend
```

### 2. Bağımlılıkları Yükleyin
```bash
composer install
```

### 3. Environment Ayarları
```bash
cp .env.example .env
php artisan key:generate
```

`.env` dosyasını düzenleyin:
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ucl_simulation
DB_USERNAME=root
DB_PASSWORD=
```

### 4. Veritabanını Oluşturun
```bash
php artisan migrate
php artisan db:seed
```

### 5. Sunucuyu Başlatın
```bash
php artisan serve
```

API: `http://localhost:8000/api`

## 🗄️ Veritabanı Yapısı

### Tablolar

#### `leagues`
- `id`: Primary key
- `name`: Lig adı

#### `teams`
- `id`: Primary key
- `name`: Takım adı
- `country_code`: Ülke kodu (3 karakter)
- `pot`: Torba numarası (1-4)
- `power`: Takım gücü (0-100)

#### `groups`
- `id`: Primary key
- `league_id`: Lig referansı
- `name`: Grup adı (Group 1-8)

#### `group_teams`
- `id`: Primary key
- `group_id`: Grup referansı
- `team_id`: Takım referansı

#### `group_team_points`
- `id`: Primary key
- `group_id`: Grup referansı
- `team_id`: Takım referansı
- `played`: Oynanan maç
- `win`: Galibiyet
- `draw`: Beraberlik
- `loss`: Mağlubiyet
- `avarage`: Averaj
- `points`: Puan

#### `fixtures`
- `id`: Primary key
- `league_id`: Lig referansı
- `group_id`: Grup referansı (nullable)
- `stage`: Aşama (group, round_of_16, quarter_final, semi_final, final)
- `week`: Hafta (1-6 için grup aşaması)
- `match_date`: Maç tarihi
- `home_team_id`: Ev sahibi takım
- `away_team_id`: Deplasman takımı
- `leg_id`: Eşleşme UUID (playoff için)
- `leg`: Maç sırası (1 veya 2, playoff için)

#### `scores`
- `id`: Primary key
- `fixture_id`: Maç referansı
- `home_team_score`: Ev sahibi skoru
- `away_team_score`: Deplasman skoru

## 🌐 API Endpoints

### League Endpoints

#### `GET /api/league/detail`
Lig detaylarını getirir.

**Response:**
```json
{
  "status": 200,
  "message": "Success",
  "data": {
    "id": 1,
    "name": "UEFA Champions League"
  }
}
```

#### `POST /api/league/draw-groups-and-fixture`
Kura çekimi yapar ve fikstür oluşturur.

**Request:**
```json
{
  "league_id": 1
}
```

**Response:**
```json
{
  "status": 200,
  "message": "Success",
  "data": {
    "groups": [...],
    "fixtures": {...}
  }
}
```

#### `GET /api/league/get-groups/{league_id}`
Grup puan durumlarını getirir.

**Response:**
```json
{
  "status": 200,
  "message": "Success",
  "data": {
    "league_id": 1,
    "groups": [
      {
        "group_id": 1,
        "group_name": "Group 1",
        "standings": [
          {
            "position": 1,
            "team": {
              "id": 1,
              "name": "Manchester City"
            },
            "win": 2,
            "draw": 0,
            "loss": 0,
            "avarage": 4,
            "points": 6
          }
        ]
      }
    ]
  }
}
```

#### `GET /api/league/reset`
Ligi sıfırlar ve başlangıç durumuna döndürür.

**Response:**
```json
{
  "status": 200,
  "message": "Success",
  "data": "League has been reset successfully."
}
```

### Team Endpoints

#### `GET /api/team`
Tüm takımları listeler.

#### `GET /api/team/pot`
Takımları torbalara göre listeler.

**Response:**
```json
{
  "status": 200,
  "message": "Success",
  "data": {
    "pots": [
      {
        "pot": 1,
        "teams": [
          {
            "id": 1,
            "name": "Manchester City",
            "pot": 1,
            "power": 95
          }
        ]
      }
    ]
  }
}
```

#### `GET /api/team/fixture/{team_id}`
Bir takımın tüm maçlarını getirir.

### Fixture Endpoints

#### `GET /api/fixture/group/{group_id}/week/{week}/league/{league_id}`
Belirli bir grubun belirli bir haftasının maçlarını getirir.

**Response:**
```json
{
  "status": 200,
  "message": "Success",
  "data": {
    "league_id": 1,
    "week": 1,
    "group_id": 1,
    "group_name": "Group 1",
    "matches": [
      {
        "fixture_id": 1,
        "week": 1,
        "date": "2024-12-10 20:45:00",
        "home": {
          "id": 1,
          "name": "Manchester City",
          "score": 3
        },
        "away": {
          "id": 2,
          "name": "PSV Eindhoven",
          "score": 1
        },
        "played": true
      }
    ]
  }
}
```

### Play Endpoints

#### `POST /api/play/group-week-matches`
Bir sonraki grup haftasının maçlarını oynatır.

**Request:**
```json
{
  "league_id": 1
}
```

**Response:**
```json
{
  "status": 200,
  "message": "Success",
  "data": {
    "league_id": 1,
    "stage": "group",
    "played_week": 1,
    "played": 16,
    "matches": [...]
  }
}
```

### Playoff Endpoints

#### `POST /api/playoffs/r16/create`
Son 16 turu eşleşmelerini oluşturur.

#### `POST /api/playoffs/r16/play-next-leg`
Son 16 turunun bir sonraki ayağını oynatır.

#### `GET /api/playoffs/r16/matches/{league_id}`
Son 16 turu eşleşmelerini getirir.

#### `POST /api/playoffs/qf/create`
Çeyrek final eşleşmelerini oluşturur.

#### `POST /api/playoffs/qf/play-next-leg`
Çeyrek final bir sonraki ayağını oynatır.

#### `GET /api/playoffs/qf/matches/{league_id}`
Çeyrek final eşleşmelerini getirir.

#### `POST /api/playoffs/sf/create`
Yarı final eşleşmelerini oluşturur.

#### `POST /api/playoffs/sf/play-next-leg`
Yarı final bir sonraki ayağını oynatır.

#### `GET /api/playoffs/sf/matches/{league_id}`
Yarı final eşleşmelerini getirir.

#### `POST /api/playoffs/final/create`
Final maçını oluşturur.

#### `POST /api/playoffs/final/play`
Finali oynatır.

#### `GET /api/playoffs/final/match/{league_id}`
Final maçını getirir.

**Playoff Response Örneği:**
```json
{
  "status": 200,
  "message": "Success",
  "data": {
    "league_id": 1,
    "stage": "round_of_16",
    "is_two_leg": true,
    "ties": [
      {
        "leg_id": "uuid-here",
        "matches": [
          {
            "fixture_id": 97,
            "week": 7,
            "leg": 1,
            "date": "2024-12-31 22:00:00",
            "home": {
              "id": 1,
              "name": "Manchester City",
              "score": 2
            },
            "away": {
              "id": 5,
              "name": "Liverpool",
              "score": 1
            },
            "played": true
          }
        ]
      }
    ]
  }
}
```

### Prediction Endpoints

#### `GET /api/predictions`
Şampiyonluk tahminlerini getirir.

**Response:**
```json
{
  "status": 200,
  "message": "Success",
  "data": {
    "predictions": [
      {
        "team_id": 1,
        "team_name": "Manchester City",
        "group_name": "Group 1",
        "current_position": 1,
        "points": 9,
        "played": 3,
        "win": 3,
        "draw": 0,
        "loss": 0,
        "avarage": 6,
        "power": 95,
        "championship_probability": 85.5
      }
    ],
    "status": "active",
    "weeks_played": 3,
    "weeks_remaining": 3,
    "message": "Tahminler hesaplandı"
  }
}
```

### Champion Endpoint

#### `GET /api/get-champion/{league_id}`
Şampiyonu getirir (final oynatıldıktan sonra).

**Response:**
```json
{
  "status": 200,
  "message": "Success",
  "data": {
    "league_id": 1,
    "stage": "final",
    "champion": {
      "team_id": 1,
      "team_name": "Manchester City"
    }
  }
}
```

## 🔨 Servisler

### DrawGroupsService
Kura çekimi algoritması. 8 gruba 32 takımı, ülke kısıtlamalarına uyarak yerleştirir.

**Özellikler:**
- Her grupta her torbadan 1 takım
- Aynı ülkeden 2 takım aynı grupta olamaz
- Maksimum 500 deneme ile optimal dağılım
- Bellekte deneme yapıp başarılı olunca DB'ye yazma

### FixtureService
Grup aşaması fikstürü oluşturur.

**Özellikler:**
- 4 takımlı çift devreli lig sistemi
- Her takım 6 maç oynar (3 ev, 3 deplasman)
- 6 hafta boyunca her hafta 2 maç
- Salı ve Çarşamba günleri 20:45
- Deterministik algoritma (her çalıştırmada aynı eşleşmeler)

### ScoreService
Maç skorlarını simüle eder ve puan tablosunu günceller.

**Skor Algoritması:**
- Ev sahibi avantajı: +5 güç
- Güç farkına göre beraberlik olasılığı
- Güç farkına göre galibiyet olasılığı
- Maksimum 6 gol
- Otomatik puan hesaplama (G: 3, B: 1, M: 0)

### PlayOffService
Eleme turlarını yönetir.

**Özellikler:**
- Son 16: Grup 1.'leri vs 2.'leri (aynı gruptan gelmeyen)
- Çeyrek Final: Random eşleşme
- Yarı Final: Random eşleşme
- Final: Tek maç
- İki maçlı eleme: Toplam skor
- Beraberlik durumunda: Random kazanan

### PredictionService
Şampiyonluk tahminlerini hesaplar.

**Tahmin Faktörleri:**
- Mevcut puan ve sıralama
- Kalan maç sayısı
- Kalan maçlardaki rakiplerin gücü
- Puan farkı
- Ev sahibi avantajı
- Takım gücü

**Olasılık Hesaplama:**
```
- 1. sıra + büyük fark (6+ puan): %85-100
- 1. sıra + orta fark (3-5 puan): %70-85
- 1. sıra + az fark (0-2 puan): %50-70
- 2. sıra + yakın fark: %35-45
- 3. sıra: %5-15
- 4. sıra: %1
```

## ⚙️ Özellikler

### Grup Aşaması
✅ 8 grup, her grupta 4 takım
✅ Akıllı kura çekimi (ülke kısıtlaması)
✅ Çift devreli lig sistemi
✅ Otomatik fikstür oluşturma
✅ Gerçek zamanlı puan tablosu
✅ 6 haftalık sistem

### Eleme Turları
✅ Son 16 (Round of 16)
✅ Çeyrek Final (Quarter Finals)
✅ Yarı Final (Semi Finals)
✅ Final
✅ İki maçlı eleme (Final hariç)
✅ Otomatik eşleşme oluşturma
✅ Toplam skor hesaplama

### Maç Simülasyonu
✅ Güç tabanlı skor üretimi
✅ Ev sahibi avantajı
✅ Gerçekçi skor dağılımı
✅ Otomatik puan güncelleme

### Tahmin Sistemi
✅ 3. haftadan sonra aktif
✅ Dinamik olasılık hesaplama
✅ Çoklu faktör analizi
✅ Gerçek zamanlı güncelleme

## 🧮 Algoritma ve Mantık

### Kura Çekimi Algoritması
```php
1. 8 grup oluştur
2. Her pot için (1-4):
   - Takımları ülkeye göre sırala (çok olan ülkeler önce)
   - Her takım için:
     a. Uygun grupları bul:
        - Grupta bu pot'tan takım yok
        - Grupta bu ülkeden takım yok
        - Grup dolu değil (4 takımdan az)
     b. En az esnek 3 grubu seç
     c. Random birini seç ve takımı yerleştir
3. Başarısızsa baştan dene (max 500 deneme)
4. Başarılı olunca DB'ye kaydet
```

### Fikstür Algoritması (4 Takım)
```
Takımlar: [A, B, C, D]

Hafta 1: A vs D, B vs C
Hafta 2: A vs C, D vs B
Hafta 3: A vs B, C vs D
Hafta 4: D vs A, C vs B (rövanş)
Hafta 5: C vs A, B vs D (rövanş)
Hafta 6: B vs A, D vs C (rövanş)
```

### Skor Simülasyon Algoritması
```php
1. Güç hesapla:
   - Ev sahibi gücü = takım gücü + 5
   - Deplasman gücü = takım gücü

2. Beraberlik kontrolü:
   - Güç farkı küçükse (< 10): %30 beraberlik
   - Güç farkı büyükse: %12 beraberlik

3. Kazanan belirleme:
   - Ev sahibi kazanma olasılığı = 50 + (güç farkı * 0.7)
   - Min %10, Max %90

4. Gol sayısı:
   - Güç / 40 = baz gol
   - Random faktör ekle
   - Max 6 gol
```

### Playoff Eşleşme Algoritması
```php
Son 16 için:
1. Grup birincilerini al (8 takım)
2. Grup ikincilerini al (8 takım)
3. Her birinci için:
   - Kendi grubundan gelmeyen ikincileri bul
   - Random bir ikinci seç
   - Eşleştir
4. Başarısızsa tekrar dene

Diğer turlar:
1. Bir önceki turun kazananlarını al
2. Random eşleştir
```

## 🛠️ Artisan Commands
```bash
# Veritabanını sıfırla ve yeniden oluştur
php artisan db-reset

# Cache'i temizle
php artisan cache:clear

# Migrationları çalıştır
php artisan migrate:fresh --seed
```

## 📝 Error Handling

Tüm hatalar `ErrorJsonResource` ile döner:
```json
{
  "message": "Hata mesajı",
  "status": 400,
  "errors": {
    "message": ["Hata mesajı"]
  }
}
```

## 🔐 Güvenlik

- Soft Deletes kullanılıyor
- Transaction kullanımı
- Input validation
- SQL Injection koruması (Eloquent ORM)

## 📊 Performans

- Eager Loading kullanımı (N+1 problem çözümü)
- Bulk Insert işlemleri
- Index'li sorgular
- Cache kullanımı

## 🐛 Bilinen Sınırlamalar

- Playoff eşleşmeleri ülke kısıtlaması yok
- Beraberlik durumunda random kazanan (deplasman golü yok)
- Sabit 32 takım (değiştirilemez)
- Tek lig desteği

## 📞 Destek

Sorun bildirmek için: [GitHub Issues](repository-url/issues)

## 📄 Lisans

MIT License

---

**Versiyon:** 1.0.0  
**Son Güncelleme:** Aralık 2024
