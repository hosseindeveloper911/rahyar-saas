<?php
// ⚙️ تنظیمات پایه. قیمت پلن‌ها، کارت، تخفیف‌ها، اعلان سایت و … از «پنل مدیریت ← تنظیمات / پلن‌ها» قابل تغییر است.
const DEBUG=true;                            // بعد از انتشار false کنید
const TIMEZONE='Asia/Tehran';
const DB_PATH=__DIR__.'/data/rahyar.sqlite';
const ADMIN_EMAIL='admin@example.com';       // فقط هنگام ساخت اولیهٔ دیتابیس استفاده می‌شود
const ADMIN_PASSWORD='ChangeMe#2026';        // بعد از اولین ورود عوض کنید
const DEFAULT_SETTINGS=['site_name'=>'راهیار','card'=>'6037-0000-0000-0000','card_owner'=>'نام صاحب حساب','plan_days'=>'30','registration'=>'1','maintenance'=>'0','banner_on'=>'0','banner'=>'','disc_3'=>'10','disc_12'=>'25','gateway'=>'manual','zarinpal_merchant'=>'','welcome_data'=>'1','support_email'=>''];
// قیمت به تومان / ماه. محدودیت -1 یعنی نامحدود
const DEFAULT_PLANS=[
 'free'=>['Free',0,['tasks'=>30,'habits'=>3,'goals'=>3,'notes'=>10,'reports'=>false,'export'=>false,'fal'=>false,'kanban'=>false,'recur'=>false],0],
 'plus'=>['Plus',49000,['tasks'=>300,'habits'=>10,'goals'=>10,'notes'=>100,'reports'=>true,'export'=>false,'fal'=>true,'kanban'=>true,'recur'=>true],0],
 'pro'=>['Pro',99000,['tasks'=>-1,'habits'=>-1,'goals'=>-1,'notes'=>-1,'reports'=>true,'export'=>true,'fal'=>true,'kanban'=>true,'recur'=>true],1],
 'business'=>['Business',249000,['tasks'=>-1,'habits'=>-1,'goals'=>-1,'notes'=>-1,'reports'=>true,'export'=>true,'fal'=>true,'kanban'=>true,'recur'=>true],0],
];
const FAL=[
 ['دوش دیدم که ملایک در میخانه زدند / گل آدم بسرشتند و به پیمانه زدند','امروز لطفی در راه است؛ به تلاش‌های کوچکت اعتماد کن و قدم اول را بردار.'],
 ['یوسف گم‌گشته باز آید به کنعان غم مخور / کلبهٔ احزان شود روزی گلستان غم مخور','آنچه از دست رفته برمی‌گردد؛ صبور باش و برنامه‌ات را رها نکن.'],
 ['الا یا ایها الساقی ادر کأساً و ناولها / که عشق آسان نمود اول ولی افتاد مشکل‌ها','شروع آسان به نظر می‌رسد اما استمرار ارزش دارد؛ عادت‌هایت را حفظ کن.'],
 ['سال‌ها دل طلب جام جم از ما می‌کرد / وان چه خود داشت ز بیگانه تمنا می‌کرد','توانایی‌ات بیشتر از چیزی است که فکر می‌کنی؛ به خودت رجوع کن.'],
 ['دل می‌رود ز دستم صاحب‌دلان خدا را / دردا که راز پنهان خواهد شد آشکارا','تمرکزت پراکنده شده؛ چند دور پومودورو می‌تواند ذهنت را جمع کند.'],
 ['هر آن کو خاطر مجموع و یار نازنین دارد / سعادت همدم او گشت و دولت همنشین دارد','آرامش و همراهی خوب، سرمایهٔ موفقیت است؛ کارهای مهم را با خاطر جمع انجام بده.'],
];
