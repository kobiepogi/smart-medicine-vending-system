import tkinter as tk
from tkinter import ttk
from PIL import Image, ImageTk
import requests
from io import BytesIO
import cv2
from pyzbar.pyzbar import decode
import threading
import time
import serial


class MedicineKiosk:
    def __init__(self, root):
        self.root = root
        self.root.title("Medicine Dispenser Kiosk")
        self.root.geometry("1024x600")
        self.root.configure(bg='white')
        self.root.attributes('-fullscreen', True)
        self.root.after(500, lambda: self.root.attributes('-fullscreen', True))
        self.root.after(1500, lambda: self.root.attributes('-fullscreen', True))

        # ESC key to exit fullscreen
        self.root.bind('<Escape>', lambda e: self.root.attributes('-fullscreen', False))

        # API Configuration
        self.api_base = "http://localhost/medicine/api.php"
        self.web_base = "http://localhost/medicine/"

        # Serial Configuration
        self.serial_port = None
        self.serial_connected = False

        # Current state
        self.current_screen = "announcement"
        self.current_user = None
        self.announcements = []
        self.announcement_index = 0
        self.medicines = []
        self.selected_medicines = {}
        self.camera = None
        self.scanning = False
        self.settings = {}
        self.maintenance_mode = False

        # Initialize serial
        self.init_serial()

        # Create screens
        self.create_announcement_screen()
        self.create_refill_screen()
        self.create_scan_screen()
        self.create_medicine_selection_screen()
        self.create_dispensing_screen()
        self.create_complete_screen()
        self.create_limit_reached_screen()

        # Start
        self.show_announcement_screen()
        self.load_announcements()
        self.load_settings()
        self.start_slideshow()
        self.reload_settings_periodically()  # FIX: separate settings poll

    def init_serial(self):
        """Initialize serial connection to Arduino"""
        try:
            ports = ['/dev/ttyACM0', '/dev/ttyACM1', '/dev/ttyUSB0', '/dev/ttyUSB1']
            for port in ports:
                try:
                    self.serial_port = serial.Serial(port, 9600, timeout=2)
                    time.sleep(2)
                    print(f"✓ Serial connected on {port}")
                    self.serial_connected = True
                    return
                except:
                    continue
            print("⚠ No serial port found - running in simulation mode")
        except Exception as e:
            print(f"Serial initialization error: {e}")

    def send_serial_command(self, command):
        """Send command to Arduino and wait for 'done' response"""
        if not self.serial_connected or self.serial_port is None:
            print(f"SIMULATION: {command}")
            time.sleep(2)
            return True

        try:
            self.serial_port.write((command + '\n').encode())
            print(f"Sent: {command}")

            start_time = time.time()
            timeout = 30

            while time.time() - start_time < timeout:
                if self.serial_port.in_waiting > 0:
                    response = self.serial_port.readline().decode().strip()
                    print(f"Received: {response}")
                    if response.lower() == "done":
                        return True
                time.sleep(0.1)

            print(f"Timeout waiting for response to: {command}")
            return False

        except Exception as e:
            print(f"Serial communication error: {e}")
            return False

    def create_announcement_screen(self):
        """Announcement slideshow screen"""
        self.announcement_frame = tk.Frame(self.root, bg='white')

        self.announcement_label = tk.Label(
            self.announcement_frame,
            bg='white',
            text="Loading announcements...",
            font=('Segoe UI', 24),
            fg='#2d7a4f'
        )
        self.announcement_label.pack(fill=tk.BOTH, expand=True)

        self.get_medicine_button = tk.Button(
            self.announcement_frame,
            text="💊 GET MEDICINE",
            font=('Segoe UI', 28, 'bold'),
            bg='#2d7a4f',
            fg='white',
            activebackground='#246540',
            activeforeground='white',
            relief=tk.FLAT,
            cursor='hand2',
            command=self.show_scan_screen,
            bd=0
        )
        self.get_medicine_button.place(x=312, y=500, width=400, height=80)

    def create_refill_screen(self):
        """Maintenance/Refill screen"""
        self.refill_frame = tk.Frame(self.root, bg='white')

        header = tk.Frame(self.refill_frame, bg='#ff9800', height=60)
        header.pack(fill=tk.X)
        header.pack_propagate(False)

        title = tk.Label(
            header,
            text="🔧 MAINTENANCE MODE - Refill Dispensers",
            font=('Segoe UI', 22, 'bold'),
            bg='#ff9800',
            fg='white'
        )
        title.pack(pady=12)

        main = tk.Frame(self.refill_frame, bg='#fff3e0')
        main.pack(fill=tk.BOTH, expand=True, padx=20, pady=10)

        info = tk.Label(
            main,
            text="Tap a slot to refill. Each tap runs the motor in reverse to load medicine.",
            font=('Segoe UI', 12),
            bg='#fff3e0',
            fg='#555'
        )
        info.pack(pady=(0, 8))

        grid = tk.Frame(main, bg='#fff3e0')
        grid.pack(expand=True)

        self.refill_buttons = []
        for i in range(12):
            row = i // 3
            col = i % 3

            btn = tk.Button(
                grid,
                text=f"🔄 SLOT {i + 1}\nREFILL",
                font=('Segoe UI', 13, 'bold'),
                bg='#ff9800',
                fg='white',
                relief=tk.FLAT,
                cursor='hand2',
                bd=0,
                width=16,
                height=2,
                activebackground='#f57c00',
                command=lambda slot=i + 1: self.refill_slot(slot)
            )
            btn.grid(row=row, column=col, padx=6, pady=6, sticky='nsew')

            grid.grid_columnconfigure(col, weight=1, uniform='col')
            grid.grid_rowconfigure(row, weight=1, uniform='row')

            self.refill_buttons.append(btn)

        exit_btn = tk.Button(
            main,
            text="✓ EXIT MAINTENANCE MODE",
            font=('Segoe UI', 15, 'bold'),
            bg='#2d7a4f',
            fg='white',
            command=self.exit_maintenance_mode,
            relief=tk.FLAT,
            cursor='hand2',
            bd=0,
            padx=40,
            pady=12
        )
        exit_btn.pack(pady=10)

    def exit_maintenance_mode(self):
        """Exit maintenance mode and update database"""
        try:
            response = requests.post(
                f"{self.api_base}?action=update_setting",
                data={'setting_name': 'maintenance_mode', 'setting_value': '0'},
                timeout=5
            )
            data = response.json()
            if data.get('success'):
                print("✓ Maintenance mode disabled")
            else:
                print(f"✗ Failed to disable maintenance mode: {data.get('message')}")
        except Exception as e:
            print(f"Error disabling maintenance mode: {e}")
        finally:
            self.maintenance_mode = False
            self.show_announcement_screen()

    def refill_slot(self, slot):
        """Send reverse command to refill a slot"""
        btn = self.refill_buttons[slot - 1]
        original_text = btn.cget('text')
        btn.config(text=f"⏳ REFILLING\nSLOT {slot}", state=tk.DISABLED, bg='#9e9e9e')
        self.root.update()

        success = self.send_serial_command(f"M{slot}R")

        btn.config(text=original_text, state=tk.NORMAL, bg='#ff9800')
        print(f"{'✓' if success else '✗'} Slot {slot} refill {'done' if success else 'failed'}")

    def create_scan_screen(self):
        """QR Code scanning screen"""
        self.scan_frame = tk.Frame(self.root, bg='white')

        header = tk.Frame(self.scan_frame, bg='#2d7a4f', height=70)
        header.pack(fill=tk.X)
        header.pack_propagate(False)

        title = tk.Label(
            header,
            text="📱 Scan Your QR Code",
            font=('Segoe UI', 26, 'bold'),
            bg='#2d7a4f',
            fg='white'
        )
        title.pack(pady=18)

        content = tk.Frame(self.scan_frame, bg='white')
        content.pack(fill=tk.BOTH, expand=True)

        self.camera_label = tk.Label(content, bg='black', width=480, height=320)
        self.camera_label.pack(pady=15)

        self.scan_status = tk.Label(
            content,
            text="Position QR code in front of camera",
            font=('Segoe UI', 14),
            bg='white',
            fg='#555'
        )
        self.scan_status.pack(pady=8)

        cancel_btn = tk.Button(
            content,
            text="✖ CANCEL",
            font=('Segoe UI', 18, 'bold'),
            bg='#dc3545',
            fg='white',
            command=self.cancel_scan,
            relief=tk.FLAT,
            cursor='hand2',
            bd=0,
            width=15,
            height=2
        )
        cancel_btn.pack(pady=10)

    def create_limit_reached_screen(self):
        """Monthly limit reached screen"""
        self.limit_frame = tk.Frame(self.root, bg='white')

        header = tk.Frame(self.limit_frame, bg='#dc3545', height=70)
        header.pack(fill=tk.X)
        header.pack_propagate(False)

        title = tk.Label(
            header,
            text="⚠️ Monthly Limit Reached",
            font=('Segoe UI', 26, 'bold'),
            bg='#dc3545',
            fg='white'
        )
        title.pack(pady=18)

        content = tk.Frame(self.limit_frame, bg='white')
        content.pack(fill=tk.BOTH, expand=True)

        tk.Label(content, text="🚫", font=('Segoe UI', 100, 'bold'), bg='white').pack(pady=30)

        self.limit_user_label = tk.Label(
            content, text="", font=('Segoe UI', 22, 'bold'), bg='white', fg='#333'
        )
        self.limit_user_label.pack(pady=8)

        tk.Label(
            content,
            text="You have used all your medicine credits for this month.\nPlease come back next month.",
            font=('Segoe UI', 16), bg='white', fg='#666', justify=tk.CENTER
        ).pack(pady=12)

        self.limit_countdown_label = tk.Label(
            content, text="Returning to home in 10 seconds...",
            font=('Segoe UI', 14), bg='white', fg='#999'
        )
        self.limit_countdown_label.pack(pady=15)

        tk.Button(
            content, text="✓ OK", font=('Segoe UI', 18, 'bold'),
            bg='#2d7a4f', fg='white', command=self.show_announcement_screen,
            relief=tk.FLAT, cursor='hand2', bd=0, padx=60, pady=15
        ).pack(pady=5)

    def create_medicine_selection_screen(self):
        """Medicine selection screen"""
        self.medicine_frame = tk.Frame(self.root, bg='white')

        header = tk.Frame(self.medicine_frame, bg='#2d7a4f', height=70)
        header.pack(fill=tk.X)
        header.pack_propagate(False)

        self.user_name_label = tk.Label(
            header, text="👋 Welcome!", font=('Segoe UI', 26, 'bold'), bg='#2d7a4f', fg='white'
        )
        self.user_name_label.pack(pady=18)

        main = tk.Frame(self.medicine_frame, bg='#f5f5f5')
        main.pack(fill=tk.BOTH, expand=True)

        left = tk.Frame(main, bg='#f5f5f5')
        left.pack(side=tk.LEFT, fill=tk.BOTH, expand=True, padx=15, pady=15)

        tk.Label(left, text="💊 Select Medicines", font=('Segoe UI', 18, 'bold'),
                 bg='#f5f5f5', fg='#1a5a38').pack(anchor='w', pady=(0, 10))

        grid = tk.Frame(left, bg='#f5f5f5')
        grid.pack(fill=tk.BOTH, expand=True)

        self.medicine_buttons = []
        for i in range(12):
            row = i // 3
            col = i % 3

            btn = tk.Button(
                grid,
                text=f"Slot {i + 1}\nEmpty",
                font=('Segoe UI', 13, 'bold'),
                bg='#e0e0e0', fg='#999',
                relief=tk.FLAT, cursor='hand2',
                state=tk.DISABLED, bd=0,
                width=16, height=3,
                disabledforeground='#999',
                wraplength=140
            )
            btn.grid(row=row, column=col, padx=6, pady=6, sticky='nsew')
            grid.grid_columnconfigure(col, weight=1, uniform='col')
            grid.grid_rowconfigure(row, weight=1, uniform='row')
            self.medicine_buttons.append(btn)

        right = tk.Frame(main, bg='white', width=360)
        right.pack(side=tk.RIGHT, fill=tk.BOTH, padx=(0, 15), pady=15)
        right.pack_propagate(False)

        tk.Label(right, text="🛒 Your Selection", font=('Segoe UI', 18, 'bold'),
                 bg='white', fg='#1a5a38').pack(anchor='w', padx=15, pady=(0, 8))

        self.selection_count_label = tk.Label(
            right, text="0 of 3 selected", font=('Segoe UI', 13), bg='white', fg='#666'
        )
        self.selection_count_label.pack(anchor='w', padx=15, pady=(0, 12))

        table_header = tk.Frame(right, bg='#e8f5e9', height=35)
        table_header.pack(fill=tk.X, padx=15)
        table_header.pack_propagate(False)

        tk.Label(table_header, text="Medicine", font=('Segoe UI', 11, 'bold'),
                 bg='#e8f5e9', fg='#1a5a38', anchor='w').pack(side=tk.LEFT, padx=10)
        tk.Label(table_header, text="Qty", font=('Segoe UI', 11, 'bold'),
                 bg='#e8f5e9', fg='#1a5a38', anchor='center', width=8).pack(side=tk.RIGHT, padx=(0, 45))

        table_container = tk.Frame(right, bg='white', height=240)
        table_container.pack(fill=tk.X, padx=15, pady=(0, 12))
        table_container.pack_propagate(False)

        canvas = tk.Canvas(table_container, bg='white', highlightthickness=0, height=240)
        scrollbar = tk.Scrollbar(table_container, orient="vertical", command=canvas.yview)
        self.selection_list_frame = tk.Frame(canvas, bg='white')

        self.selection_list_frame.bind(
            "<Configure>",
            lambda e: canvas.configure(scrollregion=canvas.bbox("all"))
        )

        canvas.create_window((0, 0), window=self.selection_list_frame, anchor="nw", width=310)
        canvas.configure(yscrollcommand=scrollbar.set)
        canvas.pack(side="left", fill="both", expand=True)
        scrollbar.pack(side="right", fill="y")

        btn_frame = tk.Frame(right, bg='white')
        btn_frame.pack(fill=tk.X, padx=15, pady=(0, 15))

        self.confirm_btn = tk.Button(
            btn_frame, text="✓ Confirm", font=('Segoe UI', 15, 'bold'),
            bg='#2d7a4f', fg='white', command=self.proceed_to_dispense,
            relief=tk.FLAT, cursor='hand2', bd=0, state=tk.DISABLED, height=2
        )
        self.confirm_btn.pack(fill=tk.X, pady=(0, 6))

        tk.Button(
            btn_frame, text="✖ Cancel", font=('Segoe UI', 13),
            bg='#e0e0e0', fg='#555', command=self.show_announcement_screen,
            relief=tk.FLAT, cursor='hand2', bd=0, height=2
        ).pack(fill=tk.X)

    def create_dispensing_screen(self):
        """Dispensing screen"""
        self.dispensing_frame = tk.Frame(self.root, bg='white')

        header = tk.Frame(self.dispensing_frame, bg='#2d7a4f', height=70)
        header.pack(fill=tk.X)
        header.pack_propagate(False)

        tk.Label(header, text="💊 Dispensing Medicines", font=('Segoe UI', 26, 'bold'),
                 bg='#2d7a4f', fg='white').pack(pady=18)

        content = tk.Frame(self.dispensing_frame, bg='white')
        content.pack(fill=tk.BOTH, expand=True)

        tk.Label(content, text="🏥", font=('Segoe UI', 120), bg='white').pack(pady=50)

        self.dispensing_message = tk.Label(
            content, text="Please wait...", font=('Segoe UI', 22), bg='white', fg='#555'
        )
        self.dispensing_message.pack(pady=10)

        self.dispensing_counter = tk.Label(
            content, text="0/0 dispensed", font=('Segoe UI', 18, 'bold'), bg='white', fg='#2d7a4f'
        )
        self.dispensing_counter.pack(pady=10)

        style = ttk.Style()
        style.configure("Custom.Horizontal.TProgressbar",
                        background='#2d7a4f', troughcolor='#e0e0e0', borderwidth=0, thickness=8)

        self.progress = ttk.Progressbar(
            content, length=500, mode='indeterminate', style="Custom.Horizontal.TProgressbar"
        )
        self.progress.pack(pady=30)

    def create_complete_screen(self):
        """Complete screen"""
        self.complete_frame = tk.Frame(self.root, bg='white')

        header = tk.Frame(self.complete_frame, bg='#2d7a4f', height=70)
        header.pack(fill=tk.X)
        header.pack_propagate(False)

        tk.Label(header, text="✅ Success!", font=('Segoe UI', 26, 'bold'),
                 bg='#2d7a4f', fg='white').pack(pady=18)

        content = tk.Frame(self.complete_frame, bg='white')
        content.pack(fill=tk.BOTH, expand=True)

        tk.Label(content, text="✅", font=('Segoe UI', 80, 'bold'), bg='white').pack(pady=10)

        tk.Label(content, text="Medicines Dispensed Successfully",
                 font=('Segoe UI', 24, 'bold'), bg='white', fg='#1a5a38').pack(pady=8)

        self.complete_message = tk.Label(
            content, text="Please collect your medicines from the dispenser.",
            font=('Segoe UI', 16), bg='white', fg='#666'
        )
        self.complete_message.pack(pady=6)

        self.complete_summary = tk.Label(
            content, text="", font=('Segoe UI', 15), bg='white', fg='#555', justify=tk.CENTER
        )
        self.complete_summary.pack(pady=8)

        tk.Button(
            content, text="✓ Done", font=('Segoe UI', 18, 'bold'),
            bg='#2d7a4f', fg='white', command=self.show_announcement_screen,
            relief=tk.FLAT, cursor='hand2', bd=0, padx=60, pady=15
        ).pack(pady=10)

    # ── Screen navigation ──────────────────────────────────────────────────

    def show_announcement_screen(self):
        self.hide_all_screens()
        self.current_screen = "announcement"
        self.selected_medicines = {}
        self.announcement_frame.pack(fill=tk.BOTH, expand=True)

    def show_refill_screen(self):
        self.hide_all_screens()
        self.current_screen = "refill"
        self.refill_frame.pack(fill=tk.BOTH, expand=True)

    def show_scan_screen(self):
        self.hide_all_screens()
        self.current_screen = "scan"
        self.scan_status.config(text="Position QR code in front of camera")
        self.scan_frame.pack(fill=tk.BOTH, expand=True)
        self.start_camera()

    def show_medicine_selection_screen(self):
        self.hide_all_screens()
        self.current_screen = "medicine"
        self.selected_medicines = {}
        self.medicine_frame.pack(fill=tk.BOTH, expand=True)
        self.load_medicines()
        self.update_selection_display()

    def show_dispensing_screen(self):
        self.hide_all_screens()
        self.current_screen = "dispensing"
        self.dispensing_frame.pack(fill=tk.BOTH, expand=True)
        self.progress.start(10)

    def show_complete_screen(self):
        self.hide_all_screens()
        self.current_screen = "complete"
        self.complete_frame.pack(fill=tk.BOTH, expand=True)
        self.progress.stop()

    def show_limit_reached_screen(self, user_name):
        self.hide_all_screens()
        self.current_screen = "limit"
        self.limit_user_label.config(text=user_name)
        self.limit_frame.pack(fill=tk.BOTH, expand=True)
        threading.Thread(target=self.limit_countdown, args=(10,), daemon=True).start()

    def limit_countdown(self, seconds):
        for i in range(seconds, 0, -1):
            if self.current_screen != "limit":
                return
            self.root.after(0, self.limit_countdown_label.config,
                            {'text': f'Returning to home in {i} seconds...'})
            time.sleep(1)
        self.root.after(0, self.show_announcement_screen)

    def hide_all_screens(self):
        self.announcement_frame.pack_forget()
        self.refill_frame.pack_forget()
        self.scan_frame.pack_forget()
        self.medicine_frame.pack_forget()
        self.dispensing_frame.pack_forget()
        self.complete_frame.pack_forget()
        self.limit_frame.pack_forget()

    # ── Settings & announcements ───────────────────────────────────────────

    def load_settings(self):
        try:
            response = requests.get(f"{self.api_base}?action=get_settings", timeout=5)
            data = response.json()
            if data['success']:
                self.settings = data['settings']
                self.maintenance_mode = self.settings.get('maintenance_mode', '0') == '1'
                print(f"✓ Loaded settings | Maintenance: {self.maintenance_mode}")
        except Exception as e:
            print(f"Error loading settings: {e}")
            self.settings = {'maintenance_mode': '0'}
            self.maintenance_mode = False

    def reload_settings_periodically(self):
        """FIX: Poll settings every 30 seconds, not every second."""
        self.load_settings()
        self.root.after(30000, self.reload_settings_periodically)

    def load_announcements(self):
        try:
            response = requests.get(f"{self.api_base}?action=get_announcements", timeout=5)
            data = response.json()
            if data['success'] and data['announcements']:
                self.announcements = data['announcements']
                print(f"✓ Loaded {len(self.announcements)} announcements")
            else:
                self.show_default_announcement()
        except Exception as e:
            print(f"Error loading announcements: {e}")
            self.show_default_announcement()

    def show_default_announcement(self):
        self.announcement_label.config(
            text="Welcome to Medicine Dispenser\n\nPress GET MEDICINE to begin",
            font=('Segoe UI', 38, 'bold'),
            fg='#2d7a4f'
        )

    def start_slideshow(self):
        """FIX: Change slide every 5 seconds. No settings reload here."""
        if self.current_screen == "announcement":
            if self.maintenance_mode:
                self.show_refill_screen()
            elif self.announcements:
                self.show_next_announcement()
            else:
                self.show_default_announcement()
        self.root.after(5000, self.start_slideshow)

    def show_next_announcement(self):
        if not self.announcements:
            return
        announcement = self.announcements[self.announcement_index]
        try:
            image_url = self.web_base + announcement['image_path']
            response = requests.get(image_url, timeout=5)
            img = Image.open(BytesIO(response.content))
            img = img.resize((1024, 420), Image.Resampling.LANCZOS)
            photo = ImageTk.PhotoImage(img)
            self.announcement_label.configure(image=photo, text="")
            self.announcement_label.image = photo
        except Exception as e:
            print(f"Error loading image: {e}")
            self.announcement_label.config(
                text=announcement.get('title', 'Barangay Announcement'),
                font=('Segoe UI', 36, 'bold'),
                fg='#2d7a4f'
            )
        self.announcement_index = (self.announcement_index + 1) % len(self.announcements)

    # ── Camera ─────────────────────────────────────────────────────────────

    def start_camera(self):
        self.scanning = True
        threading.Thread(target=self.scan_qr_code, daemon=True).start()

    def scan_qr_code(self):
        """FIX: Camera preview routed through main thread."""
        try:
            self.camera = cv2.VideoCapture(0)
            while self.scanning and self.current_screen == "scan":
                ret, frame = self.camera.read()
                if not ret:
                    break

                decoded_objects = decode(frame)
                for obj in decoded_objects:
                    qr_data = obj.data.decode('utf-8')
                    print(f"QR Code detected: {qr_data}")
                    self.stop_camera()
                    self.root.after(0, self.verify_user, qr_data)
                    return

                frame = cv2.cvtColor(frame, cv2.COLOR_BGR2RGB)
                frame = cv2.resize(frame, (480, 320))
                img = Image.fromarray(frame)
                photo = ImageTk.PhotoImage(image=img)
                self.root.after(0, self._update_camera_label, photo)
                time.sleep(0.03)
        except Exception as e:
            print(f"Camera error: {e}")
            self.root.after(0, self.scan_status.config, {'text': 'Camera error!'})

    def _update_camera_label(self, photo):
        """FIX: Thread-safe camera label update."""
        if self.current_screen == "scan" and self.camera_label.winfo_exists():
            self.camera_label.configure(image=photo)
            self.camera_label.image = photo

    def stop_camera(self):
        self.scanning = False
        if self.camera:
            self.camera.release()
            self.camera = None

    def cancel_scan(self):
        self.stop_camera()
        self.show_announcement_screen()

    # ── User verification ──────────────────────────────────────────────────

    def verify_user(self, unique_id):
        try:
            response = requests.post(
                f"{self.api_base}?action=verify_user",
                data={'unique_id': unique_id},
                timeout=5
            )
            data = response.json()

            if data['success']:
                user = data['user']
                if user['can_transact']:
                    self.current_user = user
                    self.user_name_label.config(text=f"👋 Welcome, {user['name']}!")
                    self.show_medicine_selection_screen()
                else:
                    self.show_limit_reached_screen(user['name'])
            else:
                self.show_error_popup(data.get('message', 'User not found'))
        except Exception as e:
            print(f"Error: {e}")
            self.show_error_popup("Connection error!")

    def show_error_popup(self, message):
        """Show a fullscreen error popup then resume scanning."""
        popup = tk.Toplevel(self.root)
        popup.attributes('-fullscreen', True)
        popup.configure(bg='#dc3545')
        popup.grab_set()

        tk.Label(popup, text="❌", font=('Segoe UI', 80), bg='#dc3545', fg='white').pack(pady=(80, 10))
        tk.Label(popup, text="Access Denied", font=('Segoe UI', 32, 'bold'), bg='#dc3545', fg='white').pack()
        tk.Label(popup, text=message, font=('Segoe UI', 18), bg='#dc3545', fg='white').pack(pady=20)
        tk.Label(popup, text="Closing in 3 seconds...", font=('Segoe UI', 13), bg='#dc3545',
                 fg='#ffcccc').pack()

        def close_popup():
            popup.grab_release()
            popup.destroy()
            if self.current_screen == "scan":
                self.scan_status.config(text="Position QR code in front of camera")
                self.start_camera()

        self.root.after(3000, close_popup)

    # ── Medicine selection ─────────────────────────────────────────────────

    def load_medicines(self):
        try:
            response = requests.get(f"{self.api_base}?action=get_medicines", timeout=5)
            data = response.json()

            if data['success']:
                self.medicines = data['medicines']
                for i, btn in enumerate(self.medicine_buttons):
                    medicine = next((m for m in self.medicines if int(m['slot_number']) == i + 1), None)
                    if medicine:
                        name   = medicine['name'][:14]   + '...' if len(medicine['name'])   > 14 else medicine['name']
                        dosage = medicine['dosage'][:14] + '...' if len(medicine['dosage']) > 14 else medicine['dosage']
                        btn.config(
                            text=f"💊 {name}\n{dosage}",
                            state=tk.NORMAL,
                            bg='#2d7a4f', fg='white',
                            activebackground='#246540',
                            command=lambda m=medicine: self.add_medicine_to_selection(m)
                        )
        except Exception as e:
            print(f"Error loading medicines: {e}")

    def add_medicine_to_selection(self, medicine):
        medicine_id = medicine['id']
        total     = sum(item['quantity'] for item in self.selected_medicines.values())
        remaining = int(self.current_user['monthly_limit']) - int(self.current_user['month_transactions'])

        if total >= remaining:
            return

        # FIX: check against loaded stock quantity
        already_selected = self.selected_medicines.get(medicine_id, {}).get('quantity', 0)
        if already_selected >= int(medicine['quantity']):
            return

        if medicine_id in self.selected_medicines:
            self.selected_medicines[medicine_id]['quantity'] += 1
        else:
            self.selected_medicines[medicine_id] = {'medicine': medicine, 'quantity': 1}

        self.update_selection_display()

    def decrement_medicine(self, medicine_id):
        if medicine_id in self.selected_medicines:
            self.selected_medicines[medicine_id]['quantity'] -= 1
            if self.selected_medicines[medicine_id]['quantity'] <= 0:
                del self.selected_medicines[medicine_id]
        self.update_selection_display()

    def update_selection_display(self):
        for widget in self.selection_list_frame.winfo_children():
            widget.destroy()

        total     = sum(item['quantity'] for item in self.selected_medicines.values())
        remaining = int(self.current_user['monthly_limit']) - int(self.current_user['month_transactions'])

        self.selection_count_label.config(text=f"{total} of {remaining} selected")
        self.confirm_btn.config(state=tk.NORMAL if total > 0 else tk.DISABLED,
                                bg='#2d7a4f' if total > 0 else '#cccccc')

        if not self.selected_medicines:
            tk.Label(
                self.selection_list_frame,
                text="No medicines selected\n\n👆 Select medicines from the left",
                font=('Segoe UI', 12), bg='white', fg='#999', justify=tk.CENTER
            ).pack(pady=50)
        else:
            for idx, (medicine_id, item) in enumerate(self.selected_medicines.items()):
                medicine = item['medicine']
                qty      = item['quantity']

                bg_color = '#f9f9f9' if idx % 2 == 0 else 'white'
                row = tk.Frame(self.selection_list_frame, bg=bg_color, height=50)
                row.pack(fill=tk.X, pady=1)
                row.pack_propagate(False)

                inner = tk.Frame(row, bg=bg_color)
                inner.pack(fill=tk.BOTH, expand=True, padx=8, pady=8)

                name_text = medicine['name'][:18] + '...' if len(medicine['name']) > 18 else medicine['name']
                tk.Label(inner, text=f"💊 {name_text}", font=('Segoe UI', 11),
                         bg=bg_color, fg='#333', anchor='w').pack(side=tk.LEFT, fill=tk.BOTH, expand=True)

                tk.Label(inner, text=str(qty), font=('Segoe UI', 13, 'bold'),
                         bg=bg_color, fg='#2d7a4f', width=4).pack(side=tk.LEFT, padx=8)

                tk.Button(
                    inner, text="−", font=('Segoe UI', 14, 'bold'),
                    bg='#dc3545', fg='white',
                    command=lambda mid=medicine_id: self.decrement_medicine(mid),
                    relief=tk.FLAT, cursor='hand2', bd=0, width=3, height=1
                ).pack(side=tk.LEFT)

    # ── Dispensing ─────────────────────────────────────────────────────────

    def proceed_to_dispense(self):
        if not self.selected_medicines:
            return
        self.show_dispensing_screen()
        threading.Thread(target=self.dispense_all_medicines, daemon=True).start()

    def dispense_all_medicines(self):
        """FIX: DB recorded and checked BEFORE motor fires. No auto-dismiss."""
        total    = sum(item['quantity'] for item in self.selected_medicines.values())
        dispensed = 0
        summary  = []

        for medicine_id, item in self.selected_medicines.items():
            medicine = item['medicine']
            qty  = item['quantity']
            slot = int(medicine['slot_number'])

            for i in range(qty):
                try:
                    dispensed += 1
                    self.root.after(0, self.dispensing_counter.config,
                                    {'text': f"{dispensed}/{total} dispensed"})
                    self.root.after(0, self.dispensing_message.config,
                                    {'text': f"💊 Dispensing {medicine['name']} from Slot {slot}..."})

                    # FIX: record to DB first, only fire motor if successful
                    try:
                        response = requests.post(
                            f"{self.api_base}?action=dispense",
                            data={'user_id': self.current_user['id'],
                                  'medicine_id': medicine['id'],
                                  'quantity': 1},
                            timeout=10
                        )
                        result = response.json()
                        if not result.get('success'):
                            print(f"Skipped slot {slot}: {result.get('message')}")
                            continue
                    except Exception as e:
                        print(f"Database error: {e}")
                        continue

                    # Motor fires only after DB confirms
                    self.send_serial_command(f"M{slot}")

                except Exception as e:
                    print(f"Error dispensing: {e}")

            summary.append(f"{medicine['name']} ×{qty}")

        # UV sanitization + door unlock
        self.root.after(0, self.dispensing_message.config,
                        {'text': '🧼 UV Sanitization & Opening Door...'})
        self.send_serial_command("CLEAN")

        summary_text = "\n".join(summary)
        self.root.after(0, self.complete_summary.config, {'text': summary_text})
        self.root.after(0, self.show_complete_screen)
        # FIX: no auto-dismiss — user presses Done


if __name__ == "__main__":
    root = tk.Tk()
    app = MedicineKiosk(root)
    root.mainloop()
