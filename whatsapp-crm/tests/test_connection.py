import asyncio

from wacrm.connectors.whatsapp_web import WhatsAppWebConnector


class FakeClient:
    """Como o neonize: a tarefa de connect() fica viva até ser cancelada, mesmo depois de disconnect() e logout()."""

    async def connect(self):
        self.task = asyncio.create_task(asyncio.sleep(999))
        return self.task

    async def disconnect(self):
        pass

    async def logout(self):
        pass


def test_every_way_of_reconnecting_builds_a_new_client(tmp_path):
    async def run():
        c = WhatsAppWebConnector(str(tmp_path / "s.sqlite3"))
        made = []

        def build():
            made.append(FakeClient())
            return made[-1]

        c._build = build
        await c.start()
        await c.start()
        assert len(made) == 1  # Conectar de novo não derruba a conexão em andamento
        await c.stop()
        await c.start()
        assert c.status == "connecting" and len(made) == 2
        await c.logout()
        assert c.status == "logged_out"
        await c.start()
        assert c.status == "connecting" and len(made) == 3
        await c._set("logged_out", "desconectado no celular")
        await c.start()
        assert c.status == "connecting" and len(made) == 4
        await asyncio.sleep(0)
        assert [m.task.cancelled() for m in made] == [True, True, True, False]
        await c.stop()

    asyncio.run(run())
