from locust import HttpUser, task, between

class ProdusenUser(HttpUser):

    wait_time = between(1, 3)

    def on_start(self):
        """
        Login saat virtual user mulai
        """

        response = self.client.post(
            "/api/produsen/login",
            json={
                "Username": "iputnelayan",
                "Kata_Sandi": "111111"
            },
            name="01 Login"
        )

        if response.status_code == 200:
            data = response.json()

            if data.get("success"):
                token = data["token"]

                self.client.headers.update({
                    "Authorization": f"Bearer {token}",
                    "Accept": "application/json"
                })

    @task(5)
    def lihat_produk(self):
        self.client.get(
            "/api/produsen/produk",
            name="02 Lihat Produk"
        )

    @task(3)
    def lihat_permintaan(self):
        self.client.get(
            "/api/produsen/permintaan",
            name="03 Lihat Permintaan"
        )

    @task(2)
    def lihat_saldo(self):
        self.client.get(
            "/api/produsen/saldo",
            name="04 Lihat Saldo"
        )

    def on_stop(self):
        self.client.post(
            "/api/produsen/logout",
            name="05 Logout"
        )