const token = "f81a06374c305f6b5467ba74c84ff040f2a6beb90200ab54d9c8edccbc1d6e07";

port for communiction for php localhost:81

Find IP with ipconfig

Set API base to http://YOUR-IP:81/fleet/api

Run frontend with:

npm run dev -- --host

Open on another device:

http://YOUR-IP:5173



1️⃣ Replace localhost in your React API

Open this file:

web/src/lib/api.js

You probably have something like:

const API_BASE = "http://localhost:81/fleet/api";
Change it to:
const API_BASE = "http://10.10.10.130:81/fleet/api";

Example full file:

const API_BASE = "http://10.10.10.130:81/fleet/api";

export async function apiFetch(path, options = {}) {
  const token = localStorage.getItem("token");

  const res = await fetch(API_BASE + path, {
    headers: {
      "Content-Type": "application/json",
      ...(token ? { Authorization: `Bearer ${token}` } : {})
    },
    ...options
  });

  const data = await res.json();

  if (!res.ok) {
    throw new Error(data.message || "API error");
  }

  return data;
}

Save the file.

2️⃣ Replace localhost in your image / download links

Search your React project for:

localhost:81

Replace with:

10.10.10.130:81

Example fixes:

Photo loading

Change:

src={`http://localhost:81${p.file_path}`}

to:

src={`http://10.10.10.130:81${p.file_path}`}
Print PDF

Change:

href={`http://localhost:81/fleet/api/maintenance/job_print.php`}

to:

href={`http://10.10.10.130:81/fleet/api/maintenance/job_print.php`}
CSV export

Change:

http://localhost:81/fleet/api/audit/export.csv.php

to:

http://10.10.10.130:81/fleet/api/audit/export.csv.php
3️⃣ Start React so the network can see it

Open terminal inside your React project:

fleet/web

Run:

npm run dev -- --host

You should see something like:

Local:   http://localhost:5173
Network: http://10.10.10.130:5173

This means other devices can access it.

4️⃣ Start your backend

Open XAMPP Control Panel

Start:

Apache
MySQL

Your backend will be available at:

http://10.10.10.130:81/fleet/api
5️⃣ Test on your own computer

Open browser and go to:

http://10.10.10.130:5173

If the site loads → everything is correct.

6️⃣ Test on another device

Connect another device to the same WiFi network.

Open browser and go to:

http://10.10.10.130:5173

You should see your Fleet Maintenance System login page.

Login normally.

7️⃣ If other devices cannot connect

Check these things:

Firewall

Allow ports:

5173  (React)
81    (Apache)







Using Capacitor (recommended)
npm install @capacitor/core @capacitor/cli
npx cap init
npx cap add android
npx cap open android

Then build APK from Android Studio.