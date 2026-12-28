const URL_LOADING = '/@lib/loading.gif';
const URL_ICON_PADLOCK_1 = '/@lib/padlock-1.webp';
const URL_ICON_RELOAD = '/@lib/reload.webp';
const URL_ICON_THE_EARTH_4 = '/@lib/theearth-4.webp';
const URL_ICON_ADDRESS_BOOK = '/@lib/addressbook.webp';
const URL_ICON_SMARTPHONE = '/@lib/smartphone.webp';

function base64urlToBuffer(base64url) {
	const padding = '='.repeat((4 - (base64url.length % 4)) % 4);
	const base64 = (base64url + padding).replace(/-/g, '+').replace(/_/g, '/');
	const rawData = window.atob(base64);
	const outputArray = new Uint8Array(rawData.length);
	for (let i = 0; i < rawData.length; ++i) {
		outputArray[i] = rawData.charCodeAt(i);
	}
	return outputArray.buffer;
}
function get_GETarray() {
	let q=(decodeURI(location.search)+'&').replace(/^\?/,'').split('&');
	let queries=[];
	for (let i=0; i<q.length; i++) {
		if(q[i].length>0){
			if(q[i].indexOf('=')>0){
				query=q[i].split('=');
				queries[query[0]]=query[1];
			} else {
				queries[q[i]]=null;
			}
		}
	}
	return queries;
}
function stringToBinary(str) {
	const encoder = new TextEncoder();
	const bytes = encoder.encode(str);
	return Array.from(bytes)
		.map(byte => byte.toString(2).padStart(8, '0'))
		.join('');
}
async function toggleFullscreen(target = document.documentElement) {
	if (!document.fullscreenElement) {
		await target.requestFullscreen();
	} else {
		await document.exitFullscreen();
	}
}
document.addEventListener('DOMContentLoaded', async ()=>{
	Array.from(document.querySelectorAll('meta[http-equiv="refresh"]')).map((e)=>{
		e.content = `${e.content.split(';')[0]};${location.href.split('?')[0]}`;
		console.debug(e, e.content);
	});
});
document.addEventListener('DOMContentLoaded', async ()=>{
	// 履歴に現在の状態を追加する
	history.pushState(null, null, window.location.href);

	// 「戻る」ボタンが押されたときのイベントを検知する
	window.addEventListener('popstate', () => {
		// 強制的に指定のURLへリダイレクト（履歴を上書き）
		location.replace('./');
	});
});
document.addEventListener('DOMContentLoaded', async ()=>{
	// QR code 生成API を表示しているページのURLに上書き
	Array.from(document.querySelectorAll('img.qrcode[src^="https://api.qrserver.com/v1/create-qr-code/"]')).map((e)=>{
		e.src = e.src.split('?')[0];
		e.src += `?data=${location.href.split('?')[0]}`;
		e.alt = `QR code: ${location.href.split('?')[0]}`;
		e.title = `QR code: ${location.href.split('?')[0]}`;
	});
});
