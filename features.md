Feature Pemilihan Ketua Osis

Alur :
admin :

1. admin mencetak kode untuk login siswa
2. admin mendaftarkan calon ketua osis dan wakil ketua osis

siswa :

1. login dengan menggunakan kode yang diberikan oleh panitia osis
2. siswa akan menuju ke halaman voting dan dapat voting ke calon ketua osis

program admin :

1. route diawali (prefix) 'staf'
2. ada apa saja route untuk admin : '/pilketos', '/export-kode', dll
3. admin mengatur/manage nama ketos, waketos, kelas ketos, kelas waketos, visi, misi, foto ketos, foto waketos, nomor, total vote, dll (klo butuh).
4. manage kode, di controller, kamu buat kode yang mana untuk generate random kode dengan format (id-3random-detik / terserah)
5. kode acak tsb ditampilkan dulu, lalu ada pilihan export ke excel pakai openspout

program user :

1. ke halaman '/pemilihan-ketua-osis',
2. masukkan kode yang sudah diberikan oleh panitia, lalu klik.
3. cek kode first, jika match, maka hapus kode tersebut dari db, lalu kasih akses user ke '/pemilihan-ketua-osis/pilih'
4. jika salah kasih respond salah
5. pastikan tampilan UI, menampilkan seluruh data ketos dengan baik.
6. user memilih, lalu submit, program akan mengupdate total vote ke row baris ketos.

scope:

1. buat pastikan hanya pakai 1 controller, 1 model.
2. tampilan berdasarkan css root yang diberikan
3. buat table khusus pilketos
4. file resource/view, atur hanya pakai 1 folder. kalau di sini folder pilketos, component kalau perlu.

Feature Dokumen

Alur:

1. admin upload file office(excel, word, dll), atau file gambar, file dokumen penting lainnya.
2. data di tampilkan ke public, pastikan ada tombol download, rate limit udh ada.
3. jangan validation (untuk max file size, dll atau script file atau exe)
4. buat grouping dokumen (misal ada tombol kumpulan format file pkl siswa) => dia bakal nampilin berbagai file tersebut.

program admin :

1. route diawali (prefix) 'staf' , namanya '/dokumen'
2. buat upload file, ada nama, file, dll

program user :

1. tampilin datanya berurutkan berdasarkan last upload,
2. dibantu ada pencarian.
3. klo bisa ada tag.

scope:

1. buat pastikan hanya pakai 1 controller, 1 model.
2. tampilan berdasarkan css root yang diberikan
3. buat table khusus dokumen
4. file resource/view, atur hanya pakai 1 folder. kalau di sini folder dokumen, component kalau perlu.
