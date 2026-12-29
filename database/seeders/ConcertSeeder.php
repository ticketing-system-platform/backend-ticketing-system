<?php

namespace Database\Seeders;

use App\Models\Event;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConcertSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->archivePreviousDemoEvents();

            foreach ($this->concerts() as $concert) {
                $slug = Str::slug($concert['title']);
                $banner = $concert['banner'] ?? "2027/{$slug}.webp";
                $event = Event::firstOrCreate(['slug' => $slug], [
                    'title' => $concert['title'],
                    'description' => $concert['description'],
                    'venue' => $concert['venue'],
                    'start_at' => $concert['start_at'],
                    'banner' => asset("images/concerts/{$banner}"),
                    'status' => 'published',
                ]);

                if ($event->wasRecentlyCreated) {
                    $event->ticketTypes()->createMany($concert['tickets']);
                }
            }
        });
    }

    /**
     * @return list<array{name: string, price: int, quota: int}>
     */
    private function tickets(string $genre, int $regular, int $vip, int $vvip, int $royal): array
    {
        [$regularSeats, $vipSeats, $vvipSeats, $royalSeats] = match ($genre) {
            'jazz' => [180, 80, 32, 8],
            'blues' => [160, 64, 24, 12],
            'orchestra' => [600, 240, 96, 24],
            'keroncong' => [200, 80, 40, 16],
            'opera' => [640, 240, 80, 20],
            'soul' => [320, 144, 48, 16],
            'classical' => [60, 32, 20, 8],
        };

        return [
            ['name' => 'Reguler', 'price' => $regular, 'quota' => $regularSeats],
            ['name' => 'VIP', 'price' => $vip, 'quota' => $vipSeats],
            ['name' => 'VVIP', 'price' => $vvip, 'quota' => $vvipSeats],
            ['name' => 'Royal', 'price' => $royal, 'quota' => $royalSeats],
        ];
    }

    /**
     * Jadwal tetap dalam WIB. Tujuh konser pembuka memakai nama berkas aslinya.
     *
     * @return list<array{title: string, venue: string, start_at: string, banner?: string, description: string, tickets: list<array{name: string, price: int, quota: int}>}>
     */
    private function concerts(): array
    {
        return [
            [
                'title' => 'Midnight Jazz Royale',
                'venue' => 'Grand Ballroom Hotel Mulia, Jakarta',
                'start_at' => '2027-01-16 20:00:00',
                'banner' => 'jazz.webp',
                'description' => "Saksofon tenor membuka malam dengan balada jazz. Di bawah lampu kristal, pianis dan pemain kontrabas bergantian mengambil alih melodi sebelum ketiganya bertemu dalam sesi swing.\n\nDelapan kursi Royal mengelilingi meja di sisi panggung. Seusai pertunjukan, para tamu Royal dapat berbincang dengan trio pengisi acara.",
                'tickets' => $this->tickets('jazz', 750_000, 1_500_000, 2_500_000, 3_500_000),
            ],
            [
                'title' => 'The Golden Blues Night',
                'venue' => 'Sapphire Music Hall, Bandung',
                'start_at' => '2027-01-23 20:00:00',
                'banner' => 'blues.webp',
                'description' => "Dari petikan pelan gitar elektrik hingga solo panjang di bawah sorot biru, kuartet blues ini membawa penonton menyusuri perpindahan gaya Delta ke Chicago. Piano, bas, dan drum mengiringi sesi improvisasi di pengujung malam.\n\nTiket Royal mencakup kursi di depan panggung dan akses ke sesi uji suara bersama gitaris utama.",
                'tickets' => $this->tickets('blues', 650_000, 1_200_000, 1_850_000, 2_500_000),
            ],
            [
                'title' => 'Imperial Symphony Orchestra',
                'venue' => 'Aula Simfonia Jakarta, Kemayoran',
                'start_at' => '2027-01-30 19:30:00',
                'banner' => 'orchestra.webp',
                'description' => "Delapan puluh musisi membawakan konser orkestra dalam dua babak. Petikan harpa dan gesekan biola mengantar bagian pertama. Setelah jeda, tiup logam dan timpani memimpin seluruh orkestra menuju finale.\n\nPemegang tiket Royal mendapat tempat duduk di tengah auditorium dan undangan mengikuti geladi bersih bersama dirigen.",
                'tickets' => $this->tickets('orchestra', 1_500_000, 2_750_000, 4_500_000, 7_500_000),
            ],
            [
                'title' => 'Mahakarya Keroncong Nusantara',
                'venue' => 'Pendopo Ageng Mangkunegaran, Solo',
                'start_at' => '2027-02-06 19:00:00',
                'banner' => 'keroncong.webp',
                'description' => "Di bawah lampu gantung pendopo, petikan cak dan cuk bersahutan dengan selo yang dimainkan seperti kendang. Gesekan biola mengiringi sang biduan membawakan keroncong asli, stambul, dan langgam Jawa.\n\nTamu Royal duduk di baris terdepan dan menikmati jamuan teh serta kudapan khas Solo bersama para pemain.",
                'tickets' => $this->tickets('keroncong', 500_000, 900_000, 1_400_000, 2_000_000),
            ],
            [
                'title' => 'Elegance of Italian Opera',
                'venue' => 'Teater Jakarta, Taman Ismail Marzuki',
                'start_at' => '2027-02-13 19:00:00',
                'banner' => 'opera.webp',
                'description' => "Seorang sopran dan tenor bergantian membawakan aria serta duet dari opera Italia, diiringi orkestra dan paduan suara. Pergantian tata panggung dan kostum menandai setiap adegan. Terjemahan bahasa Indonesia tersedia sepanjang pertunjukan.\n\nTiket Royal mencakup kursi balkon tengah, jamuan sebelum pertunjukan, dan kesempatan bertemu kedua solois.",
                'tickets' => $this->tickets('opera', 1_750_000, 3_250_000, 5_500_000, 8_500_000),
            ],
            [
                'title' => 'Velvet Soul Experience',
                'venue' => 'Grand Ballroom The Westin, Surabaya',
                'start_at' => '2027-02-20 20:00:00',
                'banner' => 'soul.webp',
                'description' => "Piano elektrik dan satu suara membuka konser soul dan R&B ini. Begitu lampu panggung berubah ungu, bas, drum, dan harmoni vokal latar masuk untuk mengubah suasana dari balada akustik ke irama funk.\n\nTamu Royal menikmati pertunjukan dari sofa di dekat panggung dan mendapat akses ke set akustik tambahan setelah konser.",
                'tickets' => $this->tickets('soul', 850_000, 1_600_000, 2_650_000, 3_750_000),
            ],
            [
                'title' => 'Grand Piano & Violin Gala',
                'venue' => 'Royal Ambarrukmo, Yogyakarta',
                'start_at' => '2027-02-27 19:30:00',
                'banner' => 'classical.webp',
                'description' => "Dalam cahaya lilin, dua solois memainkan sonata klasik untuk piano dan biola. Di sela penampilan solo, keduanya bercerita tentang cara mereka saling memberi isyarat saat bertukar melodi dalam duet.\n\nHanya ada 120 kursi untuk resital ini. Tiket Royal mencakup kursi di sisi grand piano dan makan malam bersama kedua solois.",
                'tickets' => $this->tickets('classical', 1_250_000, 2_250_000, 3_750_000, 5_500_000),
            ],
            [
                'title' => 'Jazz Trumpet Nocturne',
                'venue' => 'Emerald Ballroom, Jakarta',
                'start_at' => '2027-03-06 20:00:00',
                'description' => "Solo trompet membuka malam dengan balada jazz di bawah cahaya zamrud. Piano dan kontrabas menyambutnya dengan irama swing sebelum ketiganya bertukar giliran berimprovisasi.\n\nTamu Royal dapat mengikuti sesi latihan bersama trio sebelum pintu dibuka.",
                'tickets' => $this->tickets('jazz', 900_000, 1_700_000, 2_800_000, 4_150_000),
            ],
            [
                'title' => 'Delta Blues in Amber',
                'venue' => 'Amber Listening Room, Bandung',
                'start_at' => '2027-03-13 20:30:00',
                'description' => "Petikan gitar resonator mengiringi kisah perjalanan seorang penyanyi blues. Di antara bait lagu, harmonika menjawab luncuran nada gitar di bawah cahaya lampu berwarna madu.\n\nTiket Royal mencakup kursi di meja depan dan peragaan teknik slide oleh sang gitaris.",
                'tickets' => $this->tickets('blues', 725_000, 1_350_000, 2_100_000, 2_900_000),
            ],
            [
                'title' => 'Orkestra Cahaya Bulan',
                'venue' => 'Aula Candra Kirana, Surabaya',
                'start_at' => '2027-03-20 19:30:00',
                'description' => "Di bawah proyeksi bulan purnama, gesekan dawai membuka suita bertema malam. Dirigen memberi isyarat kepada kelompok tiup logam untuk memimpin babak kedua hingga timpani mengakhiri pertunjukan.\n\nTamu Royal dapat menyaksikan geladi bagian akhir dari balkon tengah.",
                'tickets' => $this->tickets('orchestra', 1_650_000, 3_050_000, 4_950_000, 8_250_000),
            ],
            [
                'title' => 'Keroncong Melati Putih',
                'venue' => 'Pendopo Sekar Arum, Yogyakarta',
                'start_at' => '2027-03-26 19:00:00',
                'description' => "Biduan berkebaya putih melantunkan langgam Jawa di antara untaian melati. Petikan cak dan cuk mengisi sela vokal sebelum ritme selo membawa penonton ke bagian stambul.\n\nKursi Royal berada di serambi depan dengan sajian teh melati dan jajanan pasar saat jeda.",
                'tickets' => $this->tickets('keroncong', 575_000, 1_025_000, 1_600_000, 2_300_000),
            ],
            [
                'title' => 'Opera Mawar Merah',
                'venue' => 'Teater Puspawarna, Jakarta',
                'start_at' => '2027-03-27 19:30:00',
                'description' => "Setangkai mawar merah mempertemukan dua kekasih di balkon istana. Sang sopran menyanyikan aria perpisahan sebelum tenor menjawabnya dari balik tirai dalam opera dua babak ini.\n\nTiket Royal termasuk kursi balkon tengah dan kunjungan ke ruang kostum setelah tirai turun.",
                'tickets' => $this->tickets('opera', 1_900_000, 3_525_000, 5_900_000, 9_300_000),
            ],
            [
                'title' => 'Soul in Indigo',
                'venue' => 'Indigo Supper Club, Medan',
                'start_at' => '2027-04-03 20:00:00',
                'description' => "Di bawah sorot nila, vokalis utama menyanyikan balada soul dengan iringan band. Tiga penyanyi latar menyambut setiap penggalan vokalnya dan mengajak penonton bernyanyi bersama.\n\nTamu Royal mendapat meja di sisi panggung serta akses ke satu set vokal tambahan.",
                'tickets' => $this->tickets('soul', 950_000, 1_800_000, 2_950_000, 4_175_000),
            ],
            [
                'title' => 'Resital Selo Senja',
                'venue' => 'Paviliun Bukit Citra, Bandung',
                'start_at' => '2027-04-10 17:00:00',
                'description' => "Di balik dinding kaca, matahari turun di perbukitan saat solo selo dimulai. Gesekan panjang sang solis disambut oleh biola dan kontrabas dalam rangkaian suita untuk ansambel gesek.\n\nPemegang tiket Royal menikmati teh sore dan dapat berdiskusi dengan sang solis seusai resital.",
                'tickets' => $this->tickets('classical', 1_350_000, 2_425_000, 4_050_000, 5_950_000),
            ],
            [
                'title' => 'Jazz di Taman Kaca',
                'venue' => 'Rumah Kaca Anggrek, Bogor',
                'start_at' => '2027-04-17 18:30:00',
                'description' => "Saksofon membuka konser jazz di antara dedaunan rumah kaca. Kuartet beralih dari bossa nova ke swing saat lampu taman menyala, dengan kontrabas dan drum menjaga ketukan.\n\nTiket Royal mencakup santap senja di taman serta tempat duduk di depan kuartet.",
                'tickets' => $this->tickets('jazz', 975_000, 1_850_000, 3_025_000, 4_475_000),
            ],
            [
                'title' => 'Blues Harmonica Club',
                'venue' => 'Klub Biru Braga, Bandung',
                'start_at' => '2027-04-24 20:00:00',
                'description' => "Lengking harmonika menjawab riff gitar elektrik di panggung klub. Sang pemain mengubah warna nada dengan telapak tangan sebelum mengajak gitaris berduet dalam irama Chicago blues.\n\nTamu Royal dapat menyaksikan uji suara dan berbincang tentang teknik harmonika.",
                'tickets' => $this->tickets('blues', 750_000, 1_400_000, 2_175_000, 3_000_000),
            ],
            [
                'title' => 'Orkestra Seribu Lilin',
                'venue' => 'Aula Kencana, Semarang',
                'start_at' => '2027-05-01 19:30:00',
                'description' => "Barisan lilin mengitari orkestra saat kelompok gesek memainkan serenada pembuka. Suling dan klarinet bergiliran memimpin melodi sebelum seluruh pemain membawakan wals penutup.\n\nTiket Royal mencakup kursi tengah, jamuan sebelum konser, dan buku program bertanda tangan dirigen.",
                'tickets' => $this->tickets('orchestra', 1_850_000, 3_425_000, 5_550_000, 9_250_000),
            ],
            [
                'title' => 'Keroncong Biola Batik',
                'venue' => 'Pendopo Laweyan, Solo',
                'start_at' => '2027-05-08 19:00:00',
                'description' => "Di depan bentangan batik, pemain biola mengawali langgam dengan cengkok khas Jawa. Cak dan cuk mengatur irama stambul sebelum biola kembali membawakan melodi utama.\n\nPemegang tiket Royal dapat melihat koleksi batik panggung bersama perancangnya.",
                'tickets' => $this->tickets('keroncong', 625_000, 1_125_000, 1_750_000, 2_500_000),
            ],
            [
                'title' => 'Opera Topeng Venesia',
                'venue' => 'Teater Rialto, Surabaya',
                'start_at' => '2027-05-14 19:00:00',
                'description' => "Di pesta topeng Venesia, dua suara saling mengenali di tengah kerumunan. Sopran dan tenor menyanyikan duet rahasia yang disela oleh paduan suara bertopeng.\n\nTiket Royal mencakup kursi balkon, jamuan pembuka, dan tur tata panggung istana.",
                'tickets' => $this->tickets('opera', 2_100_000, 3_875_000, 6_500_000, 10_300_000),
            ],
            [
                'title' => 'Soul at the Keys',
                'venue' => 'Copper Room, Jakarta',
                'start_at' => '2027-05-15 20:00:00',
                'description' => "Sang vokalis mengiringi balada soul dengan piano elektrik. Setelah tiga lagu pembuka, pemain bas, drum, dan saksofon mengubah irama menjadi funk.\n\nTamu Royal mendapat kursi di sisi tuts dan kesempatan menyimak aransemen akustik tambahan.",
                'tickets' => $this->tickets('soul', 1_000_000, 1_900_000, 3_100_000, 4_400_000),
            ],
            [
                'title' => 'Klasik Empat Dawai',
                'venue' => 'Balai Pualam, Malang',
                'start_at' => '2027-05-22 19:30:00',
                'description' => "Dua biola, viola, dan selo membuka percakapan dalam kuartet gesek. Para pemain saling meneruskan satu tema pendek hingga keempat suara menyatu di penghujung konser.\n\nTamu Royal duduk di baris pertama dan dapat mendengarkan ulasan partitur bersama kuartet.",
                'tickets' => $this->tickets('classical', 1_450_000, 2_600_000, 4_350_000, 6_375_000),
            ],
            [
                'title' => 'Jazz Kontrabas Malam',
                'venue' => 'Balai Kayu Meranti, Semarang',
                'start_at' => '2027-05-29 20:30:00',
                'description' => "Kontrabas mengambil peran utama dalam pertunjukan trio jazz ini. Sang pemain memetik tema pembuka, lalu menyerahkannya kepada piano sebelum drum masuk dengan sapuan lembut.\n\nTamu Royal mendapat tempat di sisi kontrabas dan akses ke latihan trio.",
                'tickets' => $this->tickets('jazz', 825_000, 1_575_000, 2_550_000, 3_800_000),
            ],
            [
                'title' => 'Piano Blues Merah',
                'venue' => 'Red Key Lounge, Surabaya',
                'start_at' => '2027-06-05 20:00:00',
                'description' => "Dari balik piano merah, sang vokalis menyanyikan blues bertempo lambat. Ketukan drum menuntun permainan tangan kirinya ke pola bas boogie yang makin cepat.\n\nPaket Royal mencakup meja di samping piano dan sesi pengenalan teknik boogie.",
                'tickets' => $this->tickets('blues', 825_000, 1_525_000, 2_400_000, 3_300_000),
            ],
            [
                'title' => 'Orkestra Laut Selatan',
                'venue' => 'Amfiteater Karang Selatan, Gunungkidul',
                'start_at' => '2027-06-12 17:00:00',
                'description' => "Debur ombak menjadi latar konser orkestra di tebing pantai selatan. Kelompok gesek menirukan gerak air sebelum tiup logam dan perkusi memasuki bagian badai dalam suita laut.\n\nTamu Royal mendapat antar-jemput dari Yogyakarta dan kursi tengah menghadap laut.",
                'tickets' => $this->tickets('orchestra', 1_950_000, 3_600_000, 5_850_000, 9_750_000),
            ],
            [
                'title' => 'Keroncong di Tepi Kali',
                'venue' => 'Panggung Apung Bengawan, Solo',
                'start_at' => '2027-06-19 18:30:00',
                'description' => "Langgam keroncong mengalun di panggung tepi Bengawan Solo saat lampion menyala. Sang biduan mengajak pemain cak dan gitar menyambung setiap bait dengan petikan bersahutan.\n\nTamu Royal menikmati jamuan di teras tepi sungai sebelum menyaksikan pertunjukan.",
                'tickets' => $this->tickets('keroncong', 650_000, 1_175_000, 1_825_000, 2_600_000),
            ],
            [
                'title' => 'Opera Sang Naga',
                'venue' => 'Teater Mahkota, Medan',
                'start_at' => '2027-06-26 19:00:00',
                'description' => "Di bawah patung naga emas, seorang raja menyanyikan sumpah terakhirnya. Suara tenor berpadu dengan tabuhan genderang dan jawaban paduan suara istana dalam kisah perebutan takhta.\n\nTamu Royal mendapat kursi tengah dan tur properti naga bersama tim artistik.",
                'tickets' => $this->tickets('opera', 2_250_000, 4_175_000, 6_975_000, 11_025_000),
            ],
            [
                'title' => 'Soul Brass Parade',
                'venue' => 'Sasana Irama, Bandung',
                'start_at' => '2027-07-03 20:00:00',
                'description' => "Trompet dan trombon menyambut vokalis soul dengan irama funk. Setiap refrain diselingi jawaban pendek dari barisan tiup sebelum seluruh band mengajak penonton berdansa.\n\nTiket Royal memberi akses ke meja depan dan sesi improvisasi setelah konser.",
                'tickets' => $this->tickets('soul', 1_100_000, 2_100_000, 3_400_000, 4_850_000),
            ],
            [
                'title' => 'Resital Harpa Emas',
                'venue' => 'Aula Zamrud, Jakarta',
                'start_at' => '2027-07-10 19:00:00',
                'description' => "Petikan harpa berlapis emas membuka resital bersama ansambel gesek. Sang pemain menyelingi arpeggio yang lembut dengan sapuan cepat di sepanjang dawai untuk menutup setiap bagian.\n\nTamu Royal dapat mengikuti peragaan mekanisme pedal harpa seusai pertunjukan.",
                'tickets' => $this->tickets('classical', 1_500_000, 2_700_000, 4_500_000, 6_600_000),
            ],
            [
                'title' => 'Jazz di Atas Kota',
                'venue' => 'Teras Langit Sudirman, Jakarta',
                'start_at' => '2027-07-17 18:30:00',
                'description' => "Lampu kota Jakarta menyala saat sang vokalis jazz memulai balada di teras atap. Diiringi piano, kontrabas, dan drum, ia beralih dari nyanyian lirih ke improvisasi vokal tanpa kata.\n\nTamu Royal mendapat meja di sisi panggung dan jamuan saat matahari terbenam.",
                'tickets' => $this->tickets('jazz', 1_150_000, 2_175_000, 3_575_000, 5_300_000),
            ],
            [
                'title' => 'Blues di Dermaga',
                'venue' => 'Dermaga Marina, Semarang',
                'start_at' => '2027-07-23 17:00:00',
                'description' => "Gitar akustik membuka konser blues di ujung dermaga saat matahari turun. Sang penyanyi membawakan kisah pelaut dengan iringan perkusi ringan dan petikan senar baja.\n\nPaket Royal mencakup meja menghadap marina dan santap malam selepas pertunjukan.",
                'tickets' => $this->tickets('blues', 800_000, 1_475_000, 2_325_000, 3_200_000),
            ],
            [
                'title' => 'Orkestra Layar Perak',
                'venue' => 'Teater Sinema Merdeka, Bandung',
                'start_at' => '2027-07-24 19:30:00',
                'description' => "Orkestra mengiringi kisah perjalanan kereta uap di layar hitam putih. Dirigen menyelaraskan ketukan perkusi dengan laju roda kereta, lalu memberi ruang bagi oboe saat kereta melintasi lembah.\n\nTamu Royal dapat menyimak latihan sinkronisasi musik dan film dari balkon proyeksi.",
                'tickets' => $this->tickets('orchestra', 2_000_000, 3_700_000, 6_000_000, 10_000_000),
            ],
            [
                'title' => 'Keroncong Cak dan Cuk',
                'venue' => 'Pendopo Taman Budaya, Yogyakarta',
                'start_at' => '2027-07-31 19:30:00',
                'description' => "Dua pemain saling mengisi ketukan dengan petikan cak dan cuk. Dalam aransemen keroncong asli, keduanya memperagakan perubahan irama dari engkel ke dobel bersama ansambel.\n\nTamu Royal dapat mencoba kedua instrumen bersama para pemain seusai pentas.",
                'tickets' => $this->tickets('keroncong', 550_000, 1_000_000, 1_550_000, 2_200_000),
            ],
            [
                'title' => 'Opera Ratu Salju',
                'venue' => 'Teater Kristal, Jakarta',
                'start_at' => '2027-08-07 19:00:00',
                'description' => "Di tengah hujan salju panggung, sang ratu menyanyikan aria dari istana es. Sopran mengawali kisah seorang diri sebelum paduan suara masuk untuk mematahkan kutukan musim dingin.\n\nTamu Royal mendapat kursi balkon tengah dan tur tata cahaya istana es.",
                'tickets' => $this->tickets('opera', 2_350_000, 4_350_000, 7_275_000, 11_525_000),
            ],
            [
                'title' => 'Soul Dua Hati',
                'venue' => 'Rosewood Hall, Surabaya',
                'start_at' => '2027-08-14 20:00:00',
                'description' => "Dua vokalis soul bertukar bait tentang pertemuan dan perpisahan. Dalam set kedua, suara mereka menyatu dalam harmoni dengan iringan bas dan gitar yang lembut.\n\nTamu Royal mendapat meja untuk menikmati duet akustik tambahan sesudah konser.",
                'tickets' => $this->tickets('soul', 1_050_000, 2_000_000, 3_250_000, 4_625_000),
            ],
            [
                'title' => 'Gala Dua Piano',
                'venue' => 'Aula Harmoni, Bogor',
                'start_at' => '2027-08-21 19:30:00',
                'description' => "Dua pianis saling berhadapan di balik sepasang grand piano. Keduanya memainkan variasi klasik secara bergantian, lalu menyatukan dua jalur melodi dalam duet penutup.\n\nKursi Royal berada di balkon rendah dengan pandangan langsung ke kedua papan tuts.",
                'tickets' => $this->tickets('classical', 1_700_000, 3_050_000, 5_100_000, 7_475_000),
            ],
            [
                'title' => 'Jazz Gitar Manouche',
                'venue' => 'Salon Art Nouveau, Bandung',
                'start_at' => '2027-08-28 20:00:00',
                'description' => "Dua gitar akustik dan kontrabas membawa irama swing khas jazz manouche. Kedua gitaris bertukar peran dari pengiring ke pembawa melodi di tengah permainan yang kian cepat.\n\nTamu Royal mendapat meja di dekat trio dan sesi pengenalan ritme gitar manouche.",
                'tickets' => $this->tickets('jazz', 950_000, 1_800_000, 2_950_000, 4_375_000),
            ],
            [
                'title' => 'Blues Dua Gitar',
                'venue' => 'Teater Elektrik, Jakarta',
                'start_at' => '2027-09-04 20:30:00',
                'description' => "Dua gitaris blues berhadapan untuk saling membalas potongan melodi. Satu gitar mempertahankan riff pendek sementara gitar lainnya meluncur ke nada tinggi, lalu keduanya bertukar peran.\n\nTamu Royal dapat menyaksikan uji suara dan melihat perangkat efek kedua gitaris.",
                'tickets' => $this->tickets('blues', 950_000, 1_750_000, 2_750_000, 3_800_000),
            ],
            [
                'title' => 'Orkestra Bambu Nusantara',
                'venue' => 'Gedung Sora Parahyangan, Bandung',
                'start_at' => '2027-09-11 19:00:00',
                'description' => "Puluhan pemain angklung menyusun melodi dari getaran bambu. Dirigen memandu bagian angklung rendah dan tinggi untuk membawakan rangkaian lagu daerah dalam aransemen orkestra.\n\nTiket Royal mencakup lokakarya singkat bermain angklung bersama para pemain.",
                'tickets' => $this->tickets('orchestra', 1_550_000, 2_875_000, 4_650_000, 7_750_000),
            ],
            [
                'title' => 'Keroncong Dua Suara',
                'venue' => 'Pendopo Pura Laras, Semarang',
                'start_at' => '2027-09-17 19:30:00',
                'description' => "Sepasang penyanyi bergantian melantunkan pantun dalam irama keroncong. Petikan selo dan cuk mengiringi kisah perkenalan mereka hingga kedua suara menyatu dalam langgam penutup.\n\nTamu Royal mendapat kursi di depan kedua biduan dan jamuan kudapan tradisional.",
                'tickets' => $this->tickets('keroncong', 675_000, 1_225_000, 1_900_000, 2_700_000),
            ],
            [
                'title' => 'Opera Sang Pelaut',
                'venue' => 'Teater Samudra, Surabaya',
                'start_at' => '2027-09-18 19:00:00',
                'description' => "Seorang nakhoda menyanyikan aria di balik kemudi kapal yang dihantam badai. Suara bariton memimpin paduan suara awak kapal melewati tiga adegan perjalanan pulang.\n\nPaket Royal mencakup tur panggung kapal dan pertemuan dengan pemeran nakhoda.",
                'tickets' => $this->tickets('opera', 2_050_000, 3_800_000, 6_350_000, 10_050_000),
            ],
            [
                'title' => 'Soul di Taman Senja',
                'venue' => 'Taman Bougenvil, Bogor',
                'start_at' => '2027-09-25 17:00:00',
                'description' => "Di antara bunga taman, sang vokalis menyambut senja dengan balada soul. Piano elektrik dan gitar bas mengubah tempo saat lampu-lampu kecil menyala di atas penonton.\n\nTamu Royal mendapat tempat di teras taman serta sajian teh sore sebelum konser.",
                'tickets' => $this->tickets('soul', 975_000, 1_850_000, 3_025_000, 4_300_000),
            ],
            [
                'title' => 'Sonata Flute dan Piano',
                'venue' => 'Aula Sonata, Surabaya',
                'start_at' => '2027-10-02 19:30:00',
                'description' => "Tiupan flute perak mengawali sonata dengan iringan grand piano. Pianis kemudian mengambil alih tema pembuka saat suara flute bergerak membentuk variasi di atasnya.\n\nTamu Royal dapat mengikuti bincang singkat tentang teknik pernapasan bersama pemain flute.",
                'tickets' => $this->tickets('classical', 1_400_000, 2_525_000, 4_200_000, 6_150_000),
            ],
            [
                'title' => 'Jazz Vibrafon Biru',
                'venue' => 'Blue Note Pavilion, Medan',
                'start_at' => '2027-10-09 20:00:00',
                'description' => "Di bawah sorot biru, pemukul vibrafon menari di atas bilah logam. Gaung nada yang panjang berpadu dengan ketukan singkat drum dalam improvisasi kuartet jazz.\n\nPemegang tiket Royal berkesempatan menyaksikan demonstrasi pedal vibrafon sebelum konser.",
                'tickets' => $this->tickets('jazz', 1_025_000, 1_950_000, 3_175_000, 4_725_000),
            ],
            [
                'title' => 'Diva Blues Berlian',
                'venue' => 'Ruang Kristal, Semarang',
                'start_at' => '2027-10-16 20:00:00',
                'description' => "Kilau berlian mengiringi penampilan sang diva blues di bawah lampu kristal. Dengan mikrofon klasik, ia membawakan lagu tentang kehilangan sambil berbalas melodi dengan gitar elektrik.\n\nTamu Royal mendapat meja depan dan undangan ke sesi tanya jawab bersama sang diva.",
                'tickets' => $this->tickets('blues', 1_000_000, 1_850_000, 2_900_000, 4_000_000),
            ],
            [
                'title' => 'Orkestra Paduan Suara Agung',
                'venue' => 'Aula Organ Raya, Jakarta',
                'start_at' => '2027-10-23 19:30:00',
                'description' => "Paduan suara membuka konser dari undakan di belakang orkestra. Dalam bagian akhir, harmoni empat kelompok suara bertemu gesekan dawai dan gema organ pipa.\n\nTamu Royal dapat menyaksikan latihan paduan suara dan mengenal organ pipa bersama organis.",
                'tickets' => $this->tickets('orchestra', 2_150_000, 3_975_000, 6_450_000, 10_750_000),
            ],
            [
                'title' => 'Keroncong Seribu Lentera',
                'venue' => 'Taman Lampion, Malang',
                'start_at' => '2027-10-30 19:00:00',
                'description' => "Lentera merah menyala di atas panggung saat biduan melantunkan stambul. Petikan cak, cuk, dan selo membentuk iringan untuk rangkaian lagu keroncong bertema malam.\n\nTamu Royal menikmati sajian makan malam di bawah lampion sebelum pertunjukan.",
                'tickets' => $this->tickets('keroncong', 725_000, 1_300_000, 2_025_000, 2_900_000),
            ],
            [
                'title' => 'Opera Burung Merak',
                'venue' => 'Teater Pasundan, Bandung',
                'start_at' => '2027-11-06 19:00:00',
                'description' => "Sang sopran membentangkan ekor merak saat menyanyikan aria kebebasan. Gerak penari dan perubahan cahaya mengikuti perjalanan sang putri meninggalkan istana.\n\nTiket Royal termasuk kunjungan ke ruang kostum untuk melihat detail sulaman ekor merak.",
                'tickets' => $this->tickets('opera', 2_400_000, 4_450_000, 7_450_000, 11_750_000),
            ],
            [
                'title' => 'Soul Funk Bassline',
                'venue' => 'Prisma Ballroom, Jakarta',
                'start_at' => '2027-11-13 20:30:00',
                'description' => "Vokalis merangkap pemain bas memimpin set soul dan funk di bawah bola disko. Petikan basnya bersahutan dengan pukulan drum saat band beralih dari balada ke lagu dansa.\n\nTamu Royal mendapat sofa di sisi panggung dan akses ke pertunjukan tambahan bersama band.",
                'tickets' => $this->tickets('soul', 1_200_000, 2_275_000, 3_725_000, 5_275_000),
            ],
            [
                'title' => 'Resital Gitar Klasik',
                'venue' => 'Auditorium Kayu Jati, Solo',
                'start_at' => '2027-11-19 19:30:00',
                'description' => "Seorang gitaris memetik enam senar nilon di atas panggung kayu. Dari tarian Spanyol hingga variasi bertempo lambat, ia memainkan melodi dan iringan dengan satu gitar.\n\nTamu Royal dapat mengenal teknik petikan gitar klasik dalam pertemuan kecil bersama solis.",
                'tickets' => $this->tickets('classical', 1_300_000, 2_350_000, 3_900_000, 5_725_000),
            ],
            [
                'title' => 'Opera Mahkota Emas',
                'venue' => 'Teater Regalia, Jakarta',
                'start_at' => '2027-11-20 19:00:00',
                'description' => "Seorang putri mengenakan mahkota emas untuk menyanyikan sumpah penobatannya. Di tangga singgasana, paduan suara istana menanggapi aria sang sopran dalam kisah tentang warisan keluarga.\n\nTiket Royal mencakup kursi balkon utama, santap malam, dan pertemuan dengan pemeran utama.",
                'tickets' => $this->tickets('opera', 2_600_000, 4_800_000, 8_050_000, 12_750_000),
            ],
            [
                'title' => 'Keroncong Puspa Nusantara',
                'venue' => 'Pendopo Anggrek, Surabaya',
                'start_at' => '2027-11-27 19:00:00',
                'description' => "Anggrek beraneka warna mengelilingi panggung keroncong bertema bunga Nusantara. Sang biduan menyanyikan langgam dari beberapa daerah, diselingi permainan biola dan petikan cuk.\n\nTamu Royal mendapat jamuan di paviliun bunga dan kesempatan berfoto bersama ansambel.",
                'tickets' => $this->tickets('keroncong', 800_000, 1_450_000, 2_250_000, 3_200_000),
            ],
            [
                'title' => 'Electric Blues Royale',
                'venue' => 'Royal Sound Hall, Medan',
                'start_at' => '2027-12-04 20:30:00',
                'description' => "Gitar elektrik merah memimpin konser blues di bawah sorot ungu. Sang gitaris menahan nada panjang di atas ketukan pelan sebelum mengajak band menutup malam dengan irama cepat.\n\nPaket Royal mencakup meja terdepan dan sesi perkenalan dengan koleksi gitar sang solis.",
                'tickets' => $this->tickets('blues', 1_150_000, 2_125_000, 3_325_000, 4_600_000),
            ],
            [
                'title' => 'Gala Biola Musim Dingin',
                'venue' => 'Aula Pinus, Bandung',
                'start_at' => '2027-12-11 19:30:00',
                'description' => "Di antara dekorasi pohon bersalju, solo biola membuka konser musim dingin. Ansambel gesek mengiringi bagian lambat sebelum solis menutup pertunjukan dengan variasi bertempo cepat.\n\nTamu Royal mendapat kursi di tengah aula dan undangan berbincang bersama pemain biola.",
                'tickets' => $this->tickets('classical', 1_850_000, 3_325_000, 5_550_000, 8_150_000),
            ],
            [
                'title' => 'Gala Soul Borobudur',
                'venue' => 'Teras Bukit Menoreh, Magelang',
                'start_at' => '2027-12-18 18:00:00',
                'description' => "Berlatar siluet Borobudur, vokalis soul membuka gala di panggung terbuka. Harmoni penyanyi latar mengiringi balada senja sebelum seluruh band masuk ke bagian funk.\n\nTiket Royal mencakup jamuan saat senja serta antar-jemput dari pusat kota Magelang.",
                'tickets' => $this->tickets('soul', 1_450_000, 2_750_000, 4_500_000, 6_375_000),
            ],
            [
                'title' => 'Gala Jazz Natal',
                'venue' => 'Balairung Bintang, Surabaya',
                'start_at' => '2027-12-25 19:30:00',
                'description' => "Di antara dua pohon Natal, saksofon tenor membuka gala dengan irama swing. Barisan trompet dan trombon menyambutnya dalam rangkaian lagu perayaan untuk big band jazz.\n\nTamu Royal menikmati santap malam Natal dan satu set tambahan dari kuartet saksofon.",
                'tickets' => $this->tickets('jazz', 1_500_000, 2_850_000, 4_650_000, 6_900_000),
            ],
            [
                'title' => 'Orkestra Malam Tahun Baru',
                'venue' => 'Panggung Danau Senayan, Jakarta',
                'start_at' => '2027-12-31 21:00:00',
                'description' => "Orkestra mengantar pergantian tahun di tepi danau dengan latar langit Jakarta. Setelah wals pembuka dan suita perayaan, seluruh pemain menyambut hitung mundur dengan fanfare dan kembang api.\n\nTiket Royal termasuk jamuan akhir tahun dan kursi di teras utama menghadap panggung serta danau.",
                'tickets' => $this->tickets('orchestra', 3_000_000, 5_550_000, 9_000_000, 15_000_000),
            ],
        ];
    }

    private function archivePreviousDemoEvents(): void
    {
        // Pertahankan relasi pesanan dan lewati event yang sudah disunting admin.
        Event::published()
            ->whereIn('slug', [
                'jakarta-music-festival-2026',
                'tech-conference-indonesia',
                'stand-up-comedy-night',
                'workshop-uiux',
                'workshop-uiux-design',
            ])
            ->where('banner', 'like', 'https://picsum.photos/seed/%/1200/600')
            ->whereColumn('created_at', 'updated_at')
            ->update(['status' => 'draft']);
    }
}
