import asyncio, httpx, urllib.parse
from html.parser import HTMLParser
class Form(HTMLParser):
    def __init__(self): super().__init__(); self.params={}
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=="input" and a.get("name") and a.get("type") in ("hidden","radio"): self.params[a["name"]]=a.get("value","")
from mcp import ClientSession
from mcp.client.auth import OAuthClientProvider
from mcp.client.streamable_http import streamablehttp_client
from mcp.shared.auth import OAuthClientMetadata
from pydantic import AnyUrl
import os
BASE=os.environ.get('AI_MONITORING_TEST_URL','http://127.0.0.1:3417')
assert urllib.parse.urlparse(BASE).hostname=='127.0.0.1', 'Synthetic loopback fixture only'
DB=os.environ.get('AI_MONITORING_TEST_DB','/tmp/centro-ai-sdk/test.sqlite')
assert DB.startswith('/tmp/centro-ai-sdk/'), 'Use disposable fixture database'
class Storage:
    tokens=None
    client=None
    async def get_tokens(self): return self.tokens
    async def set_tokens(self,tokens): self.tokens=tokens
    async def get_client_info(self): return self.client
    async def set_client_info(self,client): self.client=client
async def main():
    storage=Storage()
    callback={}
    async with httpx.AsyncClient() as browser:
        result=await browser.get(BASE+'/login')
        assert result.status_code==200, result.status_code
        xsrf=urllib.parse.unquote(browser.cookies['XSRF-TOKEN'])
        result=await browser.post(BASE+'/login',data={'email':'sdk-test@example.invalid','password':'Synthetic SDK owner password'},headers={'X-XSRF-TOKEN':xsrf})
        assert result.status_code==302, result.status_code
        async def redirect(url):
            response=await browser.get(url)
            assert response.status_code==200, response.status_code
            form=Form(); form.feed(response.text); params=form.params
            assert 'connection_id' in params
            params['decision']='allow'
            result=await browser.post(BASE+'/monitoring/ai/oauth/authorize',data=params)
            assert result.status_code==302, result.status_code
            callback.update(urllib.parse.parse_qs(urllib.parse.urlparse(result.headers['location']).query))
        async def cb(): return callback['code'][0],callback['state'][0]
        provider=OAuthClientProvider(BASE+'/monitoring/ai/mcp',OAuthClientMetadata(redirect_uris=[AnyUrl('http://127.0.0.1:8765/callback')],client_name='SDK integration test',token_endpoint_auth_method='none',scope='monitoring:read'),storage,redirect_handler=redirect,callback_handler=cb)
        async with streamablehttp_client(BASE+'/monitoring/ai/mcp',auth=provider) as (read,write,_):
            async with ClientSession(read,write) as session:
                info=await session.initialize()
                print('SDK initialize:',info.serverInfo.name, info.protocolVersion)
                tools=await session.list_tools()
                assert len(tools.tools)==4
                result=await session.call_tool('centro_monitoring_snapshot',{'modules':'clients','limit':10})
                assert not result.isError
                import json
                data=json.loads(result.content[0].text)
                print('SDK OAuth discovery, DCR, PKCE, consent and snapshot:',len(data['data']),'records')
                assert data['data'][0]['title']=='Synthetic SDK client'
                health=await session.call_tool('centro_monitoring_health',{})
                assert not health.isError
                print('SDK health: OK; four tools discovered')
                item=await session.call_tool('centro_monitoring_item',{'type':'clients','id':data['data'][0]['entity_id']})
                assert not item.isError
                events=await session.call_tool('centro_monitoring_events',{'modules':'clients'})
                assert not events.isError
                print('SDK item and events: OK')
                old=storage.tokens.access_token
                import sqlite3, hashlib
                with sqlite3.connect(DB) as db:
                    db.execute("update ai_monitoring_grants set expires_at='2000-01-01 00:00:00' where digest=?",(hashlib.sha256(old.encode()).hexdigest(),))
                refreshed=await session.call_tool('centro_monitoring_health',{})
                assert not refreshed.isError
                assert storage.tokens.access_token!=old
                print('SDK automatic refresh after access expiry: OK')
asyncio.run(main())
