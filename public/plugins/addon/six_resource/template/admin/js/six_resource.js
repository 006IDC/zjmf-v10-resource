(function (window) {
  const old = window.onload;
  window.onload = function () {
    const C = (...a) =>
        a.map(([colKey, title, width]) => ({
          colKey,
          title,
          width,
          ...(colKey === "op" ? { fixed: "right" } : { ellipsis: true }),
        })),
      F = () => ({ page: 1, limit: 20, keyword: "", state: "" }),
      K = ["ip", "local", "device", "room", "cabinet", "fiber", "vlan", "log"];
    new Vue({
      components: { comConfig, comPagination },
      data() {
        return {
          tab: "summary",
          ipTab: "local",
          roomTab: "room",
          manage: false,
          admin: false,
          assign: false,
          excel: false,
          configured: false,
          lastSync: "",
          ipTotal: 0,
          ready: false,
          summaryLoading: false,
          roomCount: 0,
          rackCount: 0,
          stats: [],
          hints: {
            local: "搜索 IP、机房、VLAN 或归属",
            ip: "搜索 IP、网段或设备",
            device: "搜索设备、机房或归属",
            room: "搜索机房、地址或联系人",
            cabinet: "搜索机柜或机房",
            fiber: "搜索编号、端点或 VLAN",
            vlan: "搜索 VLAN、机房或网段",
            log: "搜索资源、操作或经办人",
          },
          segments: [],
          options: { rooms: [], cabinets: [], devices: [], vlans: [] },
          filters: Object.fromEntries(K.map((k) => [k, F()])),
          rows: Object.fromEntries(K.map((k) => [k, []])),
          counts: Object.fromEntries(K.map((k) => [k, 0])),
          loading: Object.fromEntries(K.map((k) => [k, false])),
          serial: Object.fromEntries(K.map((k) => [k, 0])),
          states: {
            ip: ["已使用", "空闲", "故障", "未知"],
            local: ["空闲", "预留", "故障", "在用"],
            device: ["空闲", "维护", "在用"],
            room: [],
            cabinet: [],
            fiber: ["在用", "空闲", "故障"],
            vlan: ["在用", "空闲", "预留"],
            log: [],
          },
          statsColumns: C(
            ["label", "资源", 200],
            ["total", "总量", 120],
            ["used", "在用", 120],
            ["free", "空闲", 120],
            ["other", "其他", 120],
          ),
          segmentColumns: C(
            ["room", "机房", 170],
            ["segment", "网段", 190],
            ["total", "总数", 120],
            ["used", "在用", 120],
            ["free", "空闲", 120],
            ["other", "其他", 120],
          ),
          tables: {
            ip: C(
              ["ip", "IP 地址", 145],
              ["segment", "网段", 160],
              ["room", "机房", 125],
              ["device", "设备", 140],
              ["vlan", "VLAN", 85],
              ["state", "状态", 90],
              ["note", "备注", 150],
            ),
            local: C(
              ["addresscell", "IP 地址 / 网段", 167],
              ["locationcell", "机房 / 设备", 132],
              ["vlan", "VLAN", 80],
              ["state", "状态", 84],
              ["owner", "分配时归属", 229],
              ["op", "操作", 170],
            ),
            device: C(
              ["assetcell", "设备编号 / 类型", 135],
              ["name", "名称或配置", 154],
              ["rackcell", "机房 / 机柜", 145],
              ["state", "状态", 84],
              ["owner", "分配时归属", 220],
              ["op", "操作", 170],
            ),
            room: C(
              ["name", "机房", 180],
              ["address", "地址", 230],
              ["contact", "联系人", 160],
              ["note", "备注", 170],
              ["op", "操作", 130],
            ),
            cabinet: C(
              ["room", "机房", 150],
              ["name", "机柜", 150],
              ["capacity", "总 U", 100],
              ["used", "已用 U", 100],
              ["note", "备注", 170],
              ["op", "操作", 130],
            ),
            fiber: C(
              ["code", "光纤编号", 110],
              ["room", "机房", 125],
              ["startcell", "A 端", 134],
              ["endcell", "Z 端", 134],
              ["carrier", "运营商", 93],
              ["vlan", "VLAN", 77],
              ["state", "状态", 84],
              ["op", "操作", 130],
            ),
            vlan: C(
              ["vlan", "VLAN 号", 95],
              ["name", "名称", 130],
              ["segment", "网段", 155],
              ["room", "机房", 125],
              ["ip_count", "IP 数", 76],
              ["fiber_count", "光纤数", 85],
              ["state", "状态", 90],
              ["op", "操作", 130],
            ),
          },
          logColumns: C(
            ["created", "时间", 160],
            ["action", "操作", 107],
            ["target", "对象", 170],
            ["owner", "归属", 190],
            ["operator", "经办人", 117],
            ["note", "备注", 176],
          ),
          settings: { source: "", username: "", password: "" },
          original: { source: "", username: "" },
          saving: false,
          syncing: false,
          disconnectVisible: false,
          editorVisible: false,
          editorKind: "local",
          editor: {},
          removeVisible: false,
          removeTarget: {},
          assignmentVisible: false,
          assignment: {},
          hosts: [],
          hostKeyword: "",
          hostSearchSeq: 0,
          hostResultsFor: null,
          generateVisible: false,
          generator: { cidr: "", room: "", vlan: "", note: "" },
          uploadKind: "local",
          uploading: false,
        };
      },
      computed: {
        activeKind() {
          return this.tab === "ips" ? this.ipTab : this.tab === "rooms" ? this.roomTab : this.tab;
        },
        editableKind() {
          return !["ip", "log"].includes(this.activeKind);
        },
        exportableKind() {
          return !["ip", "log"].includes(this.activeKind);
        },
        editorFields() {
          let E = this.editorKind,
            roomList = this.options.rooms.map((o) => ({ id: o.label, value: o.label, label: o.label })),
            deviceList = this.options.devices
              .filter((o) => !this.editor.room || o.room === this.editor.room)
              .map((o) => ({ id: o.id, label: o.label })),
            cabinetList = this.options.cabinets
              .filter((o) => !this.editor.room || o.room === this.editor.room)
              .map((o) => ({ id: o.id, label: o.label })),
            vlanList = this.options.vlans
              .filter((o) => o.room === this.editor.room)
              .map((o) => ({
                id: o.vlan || o.label,
                value: o.vlan || o.label,
                label: o.label,
              })),
            f = (key, label, options, placeholder) => ({ key, label, options, placeholder });
          let defs = {
            room: [f("name", "机房名称"), f("address", "地址"), f("contact", "联系人")],
            cabinet: [
              f("room", "机房", roomList),
              f("name", "机柜名称"),
              f("capacity", "总 U", null, "1–100，默认 42"),
            ],
            device: [
              f("code", "设备编号"),
              f("name", "名称或配置"),
              f("type", "类型", ["服务器", "交换机", "路由器", "其他"]),
              f("room", "机房", roomList),
              f("cabinet_id", "机柜", cabinetList),
              f("unit", "起始 U", null, "选择机柜后填写"),
              f("height", "占用 U", null, "默认 1"),
              f("state", "状态", ["空闲", "维护"]),
            ],
            local: [
              f("ip", "IP 地址"),
              f("segment", "网段", null, "可选，例如 192.0.2.0/24"),
              f("room", "机房", roomList),
              f("vlan", "VLAN", vlanList.length ? vlanList : null, "可选"),
              f("device_id", "设备", deviceList),
              f("state", "状态", ["空闲", "预留", "故障"]),
            ],
            fiber: [
              f("code", "光纤编号"),
              f("room", "机房", roomList),
              f("start_point", "A 端"),
              f("end_point", "Z 端"),
              f("start_device_id", "A 端设备", deviceList),
              f("end_device_id", "Z 端设备", deviceList),
              f("carrier", "运营商"),
              f("vlan", "VLAN", vlanList.length ? vlanList : null, "可选"),
              f("state", "状态", ["在用", "空闲", "故障"]),
            ],
            vlan: [
              f("vlan", "VLAN 号"),
              f("name", "名称"),
              f("segment", "关联网段"),
              f("room", "机房", roomList),
              f("state", "状态", ["在用", "空闲", "预留"]),
            ],
          };
          return [...(defs[E] || []), f("note", "备注")];
        },
      },
      methods: {
        async api(path, payload) {
          const r =
            payload === undefined
              ? await Axios.get("/six_resource/" + path)
              : await Axios.post("/six_resource/" + path, payload);
          const b = r.data || {};
          if (Number(b.status) !== 200) throw Error(b.msg || "操作失败");
          return b.data || {};
        },
        q(x) {
          return new URLSearchParams(
            Object.fromEntries(
              Object.entries(x).filter(([, v]) => v !== "" && v !== null && v !== undefined),
            ),
          ).toString();
        },
        error(e) {
          this.$message.error(e?.data?.msg || e?.message || "操作失败");
        },
        kindName(k) {
          return (
            {
              local: "本地 IP",
              ip: "DCIM IP",
              device: "设备",
              room: "机房",
              cabinet: "机柜",
              fiber: "光纤",
              vlan: "VLAN",
              log: "操作记录",
            }[k] || k
          );
        },
        columnsFor(k) {
          let a = k === "log" ? this.logColumns : this.tables[k] || [];
          return this.manage || (this.assign && ["device", "local"].includes(k))
            ? a
            : a.filter((c) => c.colKey !== "op");
        },
        stateTheme(s) {
          return s === "故障" ? "danger" : s === "在用" || s === "已使用" ? "success" : "default";
        },
        canExcel(k) {
          return this.manage && this.excel && !["ip", "log"].includes(k);
        },
        canAssign(k, r) {
          return this.assign && ["local", "device"].includes(k) && r.state === "空闲" && !r.host_id;
        },
        canRelease(k, r) {
          return this.assign && ["local", "device"].includes(k) && !!r.host_id;
        },
        async setup() {
          try {
            const d = await this.api("setup");
            this.manage = !!d.manage;
            this.admin = !!d.admin;
            this.assign = !!d.assign;
            this.excel = !!d.excel;
            this.configured = !!d.configured;
            this.lastSync = d.last_sync || "";
            this.ipTotal = Number(d.count || 0);
            this.settings = { source: d.source || "", username: d.username || "", password: "" };
            this.original = { source: this.settings.source, username: this.settings.username };
            this.ready = true;
          } catch (e) {
            this.error(e);
          }
        },
        async optionsLoad() {
          try {
            this.options = await this.api("options");
          } catch (e) {
            this.error(e);
          }
        },
        async loadSummary() {
          this.summaryLoading = true;
          try {
            const d = await this.api("summary");
            this.stats = d.stats || [];
            this.roomCount = d.rooms || 0;
            this.rackCount = d.cabinets || 0;
            this.segments = (d.segments || []).map((s) => ({
              ...s,
              segmentKey: JSON.stringify([s.room, s.segment]),
            }));
          } catch (e) {
            this.error(e);
          } finally {
            this.summaryLoading = false;
          }
        },
        changeTab() {
          if (this.tab === "summary") this.loadSummary();
          else if (this.tab !== "settings") this.records(this.activeKind);
        },
        changeSub() {
          this.records(this.activeKind);
        },
        search(k) {
          this.filters[k].page = 1;
          this.records(k);
        },
        page(k, e) {
          this.filters[k].page = e.current || 1;
          this.filters[k].limit = e.pageSize || 20;
          this.records(k);
        },
        async records(k) {
          const n = ++this.serial[k];
          this.loading[k] = true;
          try {
            const d = await this.api("records?" + this.q({ kind: k, ...this.filters[k] }));
            if (n !== this.serial[k]) return;
            this.rows[k] = d.list || [];
            this.counts[k] = Number(d.count || 0);
            if (k === "ip" && !this.filters.ip.keyword && !this.filters.ip.state) this.ipTotal = this.counts[k];
          } catch (e) {
            if (n === this.serial[k]) this.error(e);
          } finally {
            if (n === this.serial[k]) this.loading[k] = false;
          }
        },
        editorChanged(field) {
          if (field === "room") {
            this.editor.cabinet_id = "";
            this.editor.device_id = "";
            this.editor.start_device_id = "";
            this.editor.end_device_id = "";
            this.editor.vlan = "";
          }
        },
        open(k, row) {
          if (!this.manage) return;
          if (k !== "room" && !this.options.rooms.length)
            return this.$message.warning("请先在机房管理中登记机房");
          this.editorKind = k;
          this.editor = row
            ? { ...row }
            : {
                id: 0,
                code: "",
                type: "服务器",
                name: "",
                ip: "",
                segment: "",
                room: "",
                cabinet_id: "",
                device_id: "",
                unit: "",
                height: "1",
                capacity: "42",
                vlan: "",
                start_point: "",
                end_point: "",
                start_device_id: "",
                end_device_id: "",
                carrier: "",
                state: { local: "空闲", device: "空闲", fiber: "空闲", vlan: "预留" }[k] || "",
                note: "",
              };
          for (const field of ["cabinet_id", "start_device_id", "end_device_id", "device_id"])
            if (!this.editor[field]) this.editor[field] = "";
          if (!this.editor.cabinet_id) this.editor.unit = "";
          this.editorVisible = true;
        },
        validate() {
          let e = this.editor,
            k = this.editorKind;
          if (k === "room" && !e.name) return "请填写机房名称";
          if (
            k === "cabinet" &&
            (!e.room ||
              !e.name ||
              !Number.isInteger(Number(e.capacity)) ||
              Number(e.capacity) < 1 ||
              Number(e.capacity) > 100)
          )
            return "请选机房并填写机柜名称、1–100 的总 U";
          if (
            k === "device" &&
            (!e.code ||
              !e.name ||
              !e.room ||
              !e.type ||
              !Number.isInteger(Number(e.height)) ||
              Number(e.height) < 1)
          )
            return "请填写设备编号、名称、类型、机房和占用 U";
          if (k === "local" && (!e.ip || !e.room)) return "请填写 IP 地址和机房";
          if (k === "fiber" && (!e.code || !e.start_point || !e.end_point || !e.room))
            return "请填写光纤编号、两端和机房";
          if (k === "vlan" && (!e.name || !e.room || !e.vlan)) return "请填写 VLAN 号、名称和机房";
          if (e.vlan && (!/^\d+$/.test(String(e.vlan)) || Number(e.vlan) < 1 || Number(e.vlan) > 4094))
            return "VLAN 号须为 1–4094";
          return "";
        },
        async save() {
          if (!this.manage || this.saving) return;
          let issue = this.validate();
          if (issue) return this.$message.warning(issue);
          this.saving = true;
          try {
            let k = this.editorKind,
              fields = this.editorFields.map((f) => f.key),
              v = { kind: k, id: this.editor.id || 0 };
            fields.forEach((x) => (v[x] = this.editor[x] ?? ""));
            await this.api("save", v);
            this.editorVisible = false;
            this.$message.success("保存成功");
            await this.records(k);
            await this.optionsLoad();
            await this.loadSummary();
          } catch (e) {
            this.error(e);
          } finally {
            this.saving = false;
          }
        },
        askRemove(k, r) {
          if (!this.manage) return;
          this.removeTarget = { kind: k, id: r.id, label: r.code || r.name || r.ip || r.vlan };
          this.removeVisible = true;
        },
        async remove() {
          if (!this.manage || this.saving) return;
          this.saving = true;
          try {
            let { kind, id } = this.removeTarget;
            await this.api("remove", { kind, id });
            this.removeVisible = false;
            if (this.rows[kind].length === 1 && this.filters[kind].page > 1) this.filters[kind].page--;
            this.$message.success("删除成功");
            await this.records(kind);
            await this.optionsLoad();
            await this.loadSummary();
          } catch (e) {
            this.error(e);
          } finally {
            this.saving = false;
          }
        },
        openAssign(k, r) {
          this.assignment = {
            label: r.ip || r.code,
            owner: r.owner,
            kind: k,
            id: r.id,
            host_id: "",
            client_id: 0,
            note: "",
            release: false,
          };
          this.resetHosts();
          this.hostKeyword = "";
          this.assignmentVisible = true;
        },
        openRelease(k, r) {
          this.resetHosts();
          this.assignment = {
            label: r.ip || r.code,
            owner: r.owner,
            kind: k,
            id: r.id,
            host_id: r.host_id,
            note: "",
            release: true,
          };
          this.assignmentVisible = true;
        },
        resetHosts() {
          this.hostSearchSeq++;
          this.hostResultsFor = null;
          this.hosts = [];
          if (!this.assignment.release) this.assignment.host_id = "";
        },
        async searchHosts() {
          if (!this.assignmentVisible || this.assignment.release || this.saving) return;
          this.resetHosts();
          const seq = this.hostSearchSeq, keyword = this.hostKeyword;
          const current = () => this.assignmentVisible && !this.assignment.release &&
            seq === this.hostSearchSeq && keyword === this.hostKeyword;
          try {
            const r = await Axios.get("/host", { params: { keywords: keyword, page: 1, limit: 20 } });
            if (!current()) return;
            if (Number(r.data?.status) !== 200) throw Error(r.data?.msg || "产品查询失败");
            this.hosts = (r.data?.data?.list || []).filter((h) =>
              ["Pending", "Active", "Grace", "Suspended", "Failed"].includes(h.status),
            );
            this.hostResultsFor = keyword;
            if (!this.hosts.length) this.$message.warning("没有找到可分配的产品");
          } catch (e) {
            if (current()) this.error(e);
          }
        },
        async submitAssignment() {
          if (!this.assign || this.saving) return;
          let a = this.assignment;
          if (!a.release && (!a.host_id || this.hostResultsFor !== this.hostKeyword ||
              !this.hosts.some((h) => h.id === a.host_id))) {
            return this.$message.warning("请查询并选择当前产品");
          }
          this.saving = true;
          try {
            let h = this.hosts.find((x) => x.id === a.host_id);
            await this.api(a.release ? "release" : "allocate", {
              kind: a.kind,
              id: a.id,
              host_id: a.host_id,
              note: a.note,
              ...(a.release ? {} : { client_id: h?.client_id || 0 }),
            });
            this.assignmentVisible = false;
            this.$message.success(a.release ? "已回收" : "已分配");
            await this.records(a.kind);
            await this.loadSummary();
          } catch (e) {
            this.error(e);
          } finally {
            this.saving = false;
          }
        },
        async generate() {
          if (!this.manage || this.saving) return;
          let g = this.generator,
            m = /^((?:\d{1,3}\.){3}\d{1,3})\/(2\d|3[0-2])$/.exec(g.cidr);
          if (!m || Number(m[2]) < 20 || m[1].split(".").some((x) => Number(x) > 255) || !g.room)
            return this.$message.warning("请填写 /20–32 的 IPv4 网段和机房");
          this.saving = true;
          try {
            await this.api("generate", g);
            this.generateVisible = false;
            this.$message.success("批量生成完成");
            this.filters.local = F();
            await this.records("local");
            await this.loadSummary();
          } catch (e) {
            this.error(e);
          } finally {
            this.saving = false;
          }
        },
        async download(k, template) {
          if (!this.excel) return;
          try {
            let d = await this.api(
              "sheet?" +
                this.q({
                  kind: k,
                  ...(template
                    ? { template: 1 }
                    : { keyword: this.filters[k].keyword, state: this.filters[k].state }),
                }),
            );
            let bytes = Uint8Array.from(atob(d.base64 || ""), (x) => x.charCodeAt(0)),
              u = URL.createObjectURL(
                new Blob([bytes], {
                  type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
                }),
              ),
              a = document.createElement("a");
            a.href = u;
            a.download = (d.filename || "资源台账.xlsx").replace(/[\\/:*?"<>|]/g, "_");
            a.click();
            setTimeout(() => URL.revokeObjectURL(u), 1000);
          } catch (e) {
            this.error(e);
          }
        },
        chooseUpload(k) {
          if (!this.canExcel(k)) return;
          this.uploadKind = k;
          this.$refs.upload.value = "";
          this.$refs.upload.click();
        },
        async upload(e) {
          let file = e.target.files?.[0];
          if (!file) return;
          if (!/\.xlsx$/i.test(file.name) || file.size > 5 * 1024 * 1024)
            return this.$message.warning("请选择不超过 5 MB 的 .xlsx 文件");
          try {
            let base64 = await new Promise((ok, fail) => {
              let r = new FileReader();
              r.onload = () => ok(String(r.result).split(",")[1]);
              r.onerror = fail;
              r.readAsDataURL(file);
            });
            let d = await this.api("upload", { kind: this.uploadKind, base64 });
            this.$message.success("已新增 " + (d.count || 0) + " 条");
            await this.records(this.uploadKind);
            await this.optionsLoad();
            await this.loadSummary();
          } catch (err) {
            this.error(err);
          }
        },
        async saveSettings() {
          if (!this.admin || this.saving) return;
          let s = this.settings;
          if (!/^https:\/\/[^\s/?#]+(?:\/[^\s?#]*)?$/.test(s.source) || !s.username)
            return this.$message.warning("请填写 HTTPS DCIM 地址和 API 用户名");
          if (
            (!this.configured ||
              s.source !== this.original.source ||
              s.username !== this.original.username) &&
            !s.password
          )
            return this.$message.warning("首次配置或修改地址、用户名时需填写密码");
          this.saving = true;
          try {
            await this.api("configure", { source: s.source, username: s.username, password: s.password });
            s.password = "";
            this.$message.success("设置已保存");
            await this.setup();
          } catch (e) {
            this.error(e);
          } finally {
            this.saving = false;
          }
        },
        async disconnect() {
          if (!this.admin || this.saving || this.syncing) return;
          this.saving = true;
          try {
            await this.api("disconnect", {});
            this.disconnectVisible = false;
            this.rows.ip = [];
            this.counts.ip = 0;
            await this.setup();
            this.$message.success("已解除 DCIM 连接");
          } catch (e) {
            this.error(e);
          } finally {
            this.saving = false;
          }
        },
        async sync() {
          if (!this.admin || !this.configured || this.syncing) return;
          this.syncing = true;
          try {
            await this.api("sync", {});
            this.$message.success("同步完成");
            await this.setup();
            await this.records("ip");
            await this.loadSummary();
          } catch (e) {
            this.error(e);
          } finally {
            this.syncing = false;
          }
        },
      },
      mounted() {
        this.setup();
        this.optionsLoad();
        this.loadSummary();
      },
    }).$mount(document.getElementById("content"));
    if (typeof old === "function") old();
  };
})(window);
