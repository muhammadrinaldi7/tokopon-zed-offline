import React, { useState, useEffect } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import ChatSidebar from './Components/ChatSidebar';
import ChatStream from './Components/ChatStream';
import Customer360Drawer from './Components/Customer360Drawer';
import QuickVoucherModal from './Components/QuickVoucherModal';
import ClosingModal from './Components/ClosingModal';
import ProductPickerModal from './Components/ProductPickerModal';
import BuybackSimulatorModal from './Components/BuybackSimulatorModal';
import QuickReplyManagerModal from './Components/QuickReplyManagerModal';
import WaClosingHandoffModal from './Components/WaClosingHandoffModal';
import ClearChatModal from './Components/ClearChatModal';
import HandoverShiftModal from './Components/HandoverShiftModal';
import MekariFollowUpModal from './Components/MekariFollowUpModal';
import { executeWaFollowUp } from './utils/waFollowUp';
import axios from 'axios';

export default function CsChatIndex({
    conversations = [],
    activeConversation = null,
    messages = [],
    customerCrm = null,
    activeCoupons = [],
    pipelineStages = [],
    lostReasons = [],
    queueCounts = {},
    canManageQuickReplies = false,
    canClearChat = false,
    canCreateQuickVoucher = false,
    canUseAi = false,
    quickReplyCategories = [],
    csAgents = [],
    aiCsConfig = {},
    chatMediaConfig = null,
    filters = {},
    quickReplies = []
}) {
    const { auth, businessUnits } = usePage().props;

    const [convList, setConvList] = useState(conversations);
    const [activeConv, setActiveConv] = useState(activeConversation);
    const [activeMessages, setActiveMessages] = useState(messages);
    const [activeCrm, setActiveCrm] = useState(customerCrm);
    const [quickReplyList, setQuickReplyList] = useState(quickReplies);
    const [isUpdatingStage, setIsUpdatingStage] = useState(false);
    const [chatToast, setChatToast] = useState(null);

    const showChatToast = (message, tone = 'success') => {
        setChatToast({ message, tone });
        setTimeout(() => setChatToast(null), 4000);
    };

    // Selected product attachment for chat
    const [selectedProduct, setSelectedProduct] = useState(null);

    // 3-Column Panel (Desktop >= 1280px default terbuka, collapsible) & Drawer (< 1280px)
    const [isDesktopPanelOpen, setIsDesktopPanelOpen] = useState(true);
    const [isMobileDrawerOpen, setIsMobileDrawerOpen] = useState(false);

    // Tampilan Mobile (< md): master-detail ('list' <-> 'chat') ala WhatsApp
    const [mobileView, setMobileView] = useState(() => {
        if (typeof window !== 'undefined') {
            const params = new URLSearchParams(window.location.search);
            if (params.get('active') && activeConversation?.id) {
                return 'chat';
            }
        }
        return 'list';
    });

    // Modals state
    const [isVoucherModalOpen, setIsVoucherModalOpen] = useState(false);
    const [isClosingModalOpen, setIsClosingModalOpen] = useState(false);
    const [isProductPickerOpen, setIsProductPickerOpen] = useState(false);
    const [isBuybackModalOpen, setIsBuybackModalOpen] = useState(false);
    const [isQuickReplyManagerOpen, setIsQuickReplyManagerOpen] = useState(false);
    const [isWaHandoffModalOpen, setIsWaHandoffModalOpen] = useState(false);
    const [isSendingContactRequest, setIsSendingContactRequest] = useState(false);
    const [clearModalMode, setClearModalMode] = useState(null);
    const [isHandoverModalOpen, setIsHandoverModalOpen] = useState(false);
    const [mekariFollowUpTarget, setMekariFollowUpTarget] = useState(null);

    const handleFollowUpWa = (waFollowUp) => {
        executeWaFollowUp(waFollowUp, {
            onToast: (msg, tone = 'success') => showChatToast(msg, tone),
            onOpenMekariModal: (target) => setMekariFollowUpTarget(target),
            onResolveRoom: async () => {
                if (!activeConv?.id) return null;
                const res = await axios.post(`/crm/chat/${activeConv.id}/mekari-followup`, {
                    action: 'resolve_room',
                    topic: waFollowUp?.topic || 'Konsultasi produk Syihab Store',
                });
                if (res.data?.room_id) {
                    setActiveConv((prev) =>
                        prev
                            ? {
                                  ...prev,
                                  waFollowUp: prev.waFollowUp
                                      ? {
                                            ...prev.waFollowUp,
                                            qontakRoomId: res.data.room_id,
                                            mekariInboxUrl: res.data.open_url || prev.waFollowUp.mekariInboxUrl,
                                        }
                                      : prev.waFollowUp,
                              }
                            : prev
                    );
                }
                return res.data;
            },
            onLogOpen: () => {
                if (activeConv?.id) {
                    axios
                        .post(`/crm/chat/${activeConv.id}/mekari-followup`, {
                            action: 'log_open',
                            topic: waFollowUp?.topic || 'Konsultasi produk Syihab Store',
                        })
                        .catch(() => {});
                }
            },
        });
    };

    const handleLinkMekariRoom = async (roomInput) => {
        if (!activeConv?.id) return false;
        try {
            const res = await axios.post(`/crm/chat/${activeConv.id}/mekari-followup`, {
                action: 'link_room',
                room_input: roomInput,
            });
            if (res.data?.success && res.data.room_id) {
                setActiveConv((prev) =>
                    prev
                        ? {
                              ...prev,
                              waFollowUp: prev.waFollowUp
                                  ? {
                                        ...prev.waFollowUp,
                                        qontakRoomId: res.data.room_id,
                                        mekariInboxUrl: res.data.open_url || prev.waFollowUp.mekariInboxUrl,
                                    }
                                  : prev.waFollowUp,
                          }
                        : prev
                );
                showChatToast(res.data.message || 'Room Mekari Qontak berhasil ditautkan!');
                return true;
            }
            showChatToast(res.data?.message || 'Gagal menautkan room Mekari.', 'error');
            return false;
        } catch (err) {
            showChatToast(err.response?.data?.message || 'Gagal menautkan room Mekari.', 'error');
            return false;
        }
    };

    const handleToggleCrmPanel = () => {
        if (typeof window !== 'undefined' && window.innerWidth >= 1280) {
            setIsDesktopPanelOpen((prev) => !prev);
        } else {
            setIsMobileDrawerOpen((prev) => !prev);
        }
    };

    // Sync state when props change (e.g. from server page reload or router.get)
    useEffect(() => {
        setConvList(conversations);
    }, [conversations]);

    useEffect(() => {
        setActiveConv(activeConversation);
    }, [activeConversation]);

    useEffect(() => {
        setActiveMessages(messages);
    }, [messages]);

    useEffect(() => {
        setActiveCrm(customerCrm);
    }, [customerCrm]);

    useEffect(() => {
        setQuickReplyList(quickReplies);
    }, [quickReplies]);

    // Handle select conversation dari sidebar
    const handleSelectChat = (convId) => {
        // Di mobile, selalu buka ruang chat meski yang diklik adalah percakapan aktif saat ini
        setMobileView('chat');

        if (activeConv?.id === convId) return;

        // Reset selected product
        setSelectedProduct(null);

        // Optimistically set active conversation di UI
        const found = convList.find((c) => c.id === convId);
        if (found) {
            setActiveConv({ ...found, unreadCount: 0 });
            // Zero out unread count di list
            setConvList((prev) =>
                prev.map((c) => (c.id === convId ? { ...c, unreadCount: 0 } : c))
            );
        }

        router.get(
            '/crm/chat',
            {
                ...filters,
                active: convId,
            },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    // Simpan active conversation ID secara global agar polling helper tahu percakapan aktif
    useEffect(() => {
        if (typeof window !== 'undefined') {
            window.__tokoponActiveConvId = activeConv?.id ? parseInt(activeConv.id) : 0;
        }
        return () => {
            if (typeof window !== 'undefined') {
                window.__tokoponActiveConvId = 0;
            }
        };
    }, [activeConv?.id]);

    const applyConvProductSummary = (prodPayload) => {
        if (!prodPayload) return;
        setActiveConv((prev) =>
            prev
                ? {
                      ...prev,
                      product: {
                          id: prodPayload.id,
                          unit_id: prodPayload.unit_id || null,
                          unit_code: prodPayload.unit_code || null,
                          imei: prodPayload.imei || null,
                          masked_imei: prodPayload.masked_imei || null,
                          name: prodPayload.name,
                          itemNo: prodPayload.itemNo || prodPayload.item_no || prev.product?.itemNo || null,
                          brand: prodPayload.brand || '',
                          price: prodPayload.formatted_price || prodPayload.price_label || prodPayload.price || '',
                          numericPrice: prodPayload.numericPrice ?? prodPayload.price,
                          warehouseName: prodPayload.warehouseName || prodPayload.warehouse_name || null,
                          batteryHealth: prodPayload.batteryHealth || prodPayload.battery_health || null,
                          isSecond: prodPayload.isSecond ?? prodPayload.is_second ?? false,
                          thumbnail: prodPayload.thumbnail || prev.product?.thumbnail || null,
                      },
                  }
                : prev
        );
    };

    // Hidrasi IMEI penuh khusus CS CRM jika event WebSocket hanya membawa masked_imei + unit_id
    const hydrateFullUnitInfoForMessage = async (msgId, unitId) => {
        if (!msgId || !unitId) return;
        try {
            const res = await axios.get(`/crm/chat/unit-info/${unitId}`);
            if (res.data?.success && res.data.product) {
                setActiveMessages((prev) =>
                    prev.map((m) =>
                        parseInt(m.id) === parseInt(msgId)
                            ? { ...m, product: res.data.product }
                            : m
                    )
                );
                applyConvProductSummary(res.data.product);
            }
        } catch (err) {
            // abaikan gagal hidrasi opsional
        }
    };

    // WebSocket real-time subscription untuk percakapan aktif
    useEffect(() => {
        if (!activeConv?.id || !window.Echo) return;

        const channel = window.Echo.private(`conversation.${activeConv.id}`);

        const handleNewMessage = (e) => {
            if (activeConv?.id && parseInt(e.conversationId) === parseInt(activeConv.id)) {
                setActiveMessages((prev) => {
                    const msgText = e.message || '';
                    const msgTime = e.time || '';
                    const exists = prev.some(
                        (m) =>
                            (e.id && m.id && parseInt(m.id) === parseInt(e.id)) ||
                            (msgText !== '' && msgTime && m.time === msgTime && (m.text === msgText || m.message === msgText))
                    );
                    if (exists) return prev;

                    const userName = typeof e.user === 'object' && e.user !== null
                        ? (e.user.name || 'Pelanggan')
                        : (e.user || 'Pelanggan');

                    return [
                        ...prev,
                        {
                            id: e.id || ('rt-' + Date.now() + Math.random()),
                            sender_type: e.senderType,
                            message: msgText,
                            text: msgText,
                            time: msgTime,
                            created_at: msgTime,
                            read_at: e.senderType === 'customer' || e.senderType === 'guest' ? new Date().toISOString() : null,
                            user: userName,
                            isCs: e.senderType === 'cs',
                            attachments: e.attachments || [],
                            product: e.product || null,
                            metadata: e.metadata || null,
                        },
                    ];
                });

                if (e.id && e.product?.unit_id && !e.product?.imei) {
                    hydrateFullUnitInfoForMessage(e.id, e.product.unit_id);
                } else if (e.product) {
                    applyConvProductSummary(e.product);
                }
            }
        };

        const handleReadReceipt = (e) => {
            if (activeConv?.id && parseInt(e.conversationId) === parseInt(activeConv.id)) {
                setActiveMessages((prev) =>
                    prev.map((m) =>
                        m.sender_type === 'cs' ? { ...m, read_at: e.readAt || new Date().toISOString() } : m
                    )
                );
            }
        };

        channel.listen('.message.sent', handleNewMessage);
        channel.listen('.message.read', handleReadReceipt);

        return () => {
            channel.stopListening('.message.sent', handleNewMessage);
            channel.stopListening('.message.read', handleReadReceipt);
            window.Echo.leave(`conversation.${activeConv.id}`);
        };
    }, [activeConv?.id]);

    // Sinkronisasi pesan masuk pelanggan dari event terpadu Layout (WebSocket & Polling Safeguard)
    useEffect(() => {
        const handleIncomingFromLayout = (event) => {
            const e = event.detail;
            if (!e) return;
            const convId = parseInt(e.conversationId);
            const isActive = activeConv && parseInt(activeConv.id) === convId;

            // Jika pesan ditujukan untuk obrolan yang sedang dibuka CS, append langsung
            if (isActive) {
                setActiveMessages((prev) => {
                    const msgText = e.message || e.text || '';
                    const msgTime = e.time || '';
                    const exists = prev.some(
                        (m) =>
                            (e.id && m.id && parseInt(m.id) === parseInt(e.id)) ||
                            (msgText !== '' && msgTime && m.time === msgTime && (m.text === msgText || m.message === msgText))
                    );
                    if (exists) return prev;

                    return [
                        ...prev,
                        {
                            id: e.id || ('rt-' + Date.now() + Math.random()),
                            sender_type: e.senderType,
                            message: msgText,
                            text: msgText,
                            time: msgTime,
                            created_at: msgTime,
                            read_at: e.senderType === 'customer' || e.senderType === 'guest' ? new Date().toISOString() : null,
                            user: e.user || 'Pelanggan',
                            isCs: e.senderType === 'cs',
                            attachments: e.attachments || [],
                            product: e.product || null,
                            metadata: e.metadata || null,
                        },
                    ];
                });

                if (e.id && e.product?.unit_id && !e.product?.imei) {
                    hydrateFullUnitInfoForMessage(e.id, e.product.unit_id);
                } else if (e.product) {
                    applyConvProductSummary(e.product);
                } else if (e.convProduct) {
                    applyConvProductSummary(e.convProduct);
                }
            }

            // Update status & posisi percakapan di daftar sidebar
            setConvList((prev) => {
                const targetIndex = prev.findIndex((c) => c.id === convId);

                if (targetIndex !== -1) {
                    const target = { ...prev[targetIndex] };
                    target.lastMessage = e.message || e.text;
                    target.lastTime = e.time;
                    target.lastMessageTime = e.time;
                    if (e.senderType === 'customer' || e.senderType === 'guest') {
                        if (!isActive) {
                            target.unreadCount = (target.unreadCount || 0) + 1;
                        }
                        if (!target.awaitingReply) {
                            target.awaitingReply = true;
                            target.waitingSinceIso = new Date().toISOString();
                            target.waitingMinutes = 0;
                        }
                    }

                    // Geser ke paling atas antrean
                    const filtered = prev.filter((c) => c.id !== convId);
                    return [target, ...filtered];
                } else {
                    const userName = typeof e.user === 'object' && e.user !== null
                        ? (e.user.name || 'Pelanggan')
                        : (e.user || 'Pelanggan');

                    const newConvItem = {
                        id: convId,
                        userName: userName,
                        userInitial: (userName || 'P').charAt(0).toUpperCase(),
                        userPhone: '',
                        status: 'open',
                        closingStatus: 'none',
                        assignedToName: null,
                        assignedToId: null,
                        isAssignedToMe: false,
                        lastMessage: e.message || e.text,
                        lastTime: e.time,
                        lastMessageTime: e.time,
                        unreadCount: isActive ? 0 : 1,
                        awaitingReply: e.senderType === 'customer' || e.senderType === 'guest',
                        waitingSinceIso:
                            e.senderType === 'customer' || e.senderType === 'guest'
                                ? new Date().toISOString()
                                : null,
                        waitingMinutes: 0,
                        productName: null,
                        productImage: null,
                        businessUnitName: null,
                    };
                    return [newConvItem, ...prev];
                }
            });
        };

        window.addEventListener('tokopon:incoming-message', handleIncomingFromLayout);
        return () => {
            window.removeEventListener('tokopon:incoming-message', handleIncomingFromLayout);
        };
    }, [activeConv?.id]);

    // Claim / Release handler
    const handleClaimToggle = async (actionArg) => {
        if (!activeConv?.id) return;

        const action =
            actionArg === 'claim' || actionArg === 'release'
                ? actionArg
                : activeConv.isAssignedToMe
                ? 'release'
                : 'claim';

        try {
            const res = await axios.post(`/crm/chat/${activeConv.id}/${action}`);
            if (res.data?.success) {
                const isClaim = action === 'claim';
                const currentUserName = auth?.user?.name || 'Saya';
                const currentUserId = auth?.user?.id || null;

                setActiveConv((prev) => ({
                    ...prev,
                    assignedToName: isClaim ? (res.data.assignedToName || currentUserName) : null,
                    assignedToId: isClaim ? (res.data.assignedToId ?? currentUserId) : null,
                    assignedAt: isClaim ? (res.data.assignedAt ?? prev?.assignedAt ?? null) : null,
                    isAssignedToMe: isClaim,
                    ...(isClaim ? { aiPaused: true, aiPausedReason: res.data.aiPausedReason || 'cs_claimed' } : {}),
                    assignmentHistory: Array.isArray(res.data.assignmentHistory)
                        ? res.data.assignmentHistory
                        : prev?.assignmentHistory || [],
                }));

                setConvList((prev) =>
                    prev.map((c) =>
                        c.id === activeConv.id
                            ? {
                                  ...c,
                                  assignedToName: isClaim ? (res.data.assignedToName || currentUserName) : null,
                                  assignedToId: isClaim ? (res.data.assignedToId ?? currentUserId) : null,
                                  isAssignedToMe: isClaim,
                              }
                            : c
                    )
                );
            }
        } catch (e) {
            console.error('Gagal mengubah status penugasan CS:', e);
            alert('Gagal mengubah status penugasan: ' + (e.response?.data?.message || e.message));
        }
    };

    const handleTransferSuccess = (data) => {
        if (!activeConv?.id || !data) return;

        setActiveConv((prev) =>
            prev
                ? {
                      ...prev,
                      assignedToName: data.assignedToName ?? prev.assignedToName,
                      assignedToId: data.assignedToId ?? prev.assignedToId,
                      assignedAt: data.assignedAt ?? prev.assignedAt,
                      isAssignedToMe: Boolean(data.isAssignedToMe),
                      aiPaused: true,
                      aiPausedReason: data.aiPausedReason || 'cs_transferred',
                      assignmentHistory: Array.isArray(data.assignmentHistory)
                          ? data.assignmentHistory
                          : prev.assignmentHistory || [],
                  }
                : prev
        );

        setConvList((prev) =>
            prev.map((c) =>
                c.id === activeConv.id
                    ? {
                          ...c,
                          assignedToName: data.assignedToName ?? c.assignedToName,
                          assignedToId: data.assignedToId ?? c.assignedToId,
                          isAssignedToMe: Boolean(data.isAssignedToMe),
                      }
                    : c
            )
        );

        setIsHandoverModalOpen(false);
        showChatToast(data.message || `Handle chat berhasil dioper ke ${data.assignedToName}.`);
    };

    const handleToggleAiPause = async () => {
        if (!canUseAi || !aiCsConfig?.enabled || !activeConv?.id) return;
        try {
            const res = await axios.post(`/crm/chat/${activeConv.id}/toggle-ai`);
            if (res.data?.success) {
                setActiveConv((prev) =>
                    prev
                        ? {
                              ...prev,
                              aiPaused: Boolean(res.data.aiPaused),
                              aiPausedReason: res.data.aiPausedReason ?? null,
                          }
                        : prev
                );
                showChatToast(res.data.message || 'Status Asisten AI diperbarui.');
            }
        } catch (e) {
            showChatToast(e.response?.data?.message || 'Gagal mengubah status Asisten AI.', 'error');
        }
    };

    // Quick Stage Change handler (sinkron langsung ke CRM Pipeline)
    const handleQuickStageChange = async (stageId) => {
        if (!activeConv?.id || !stageId) return;
        const targetStage = pipelineStages.find((s) => Number(s.id) === Number(stageId));
        if (!targetStage) return;

        // Jika transaksi terakhir sudah WON/LOST, arahkan CS membuka transaksi baru dulu agar tidak menimpa/double-closing
        if (activeConv.stageType === 'won' || activeConv.stageType === 'lost') {
            showChatToast(
                `Transaksi saat ini sudah ${activeConv.stageName || activeConv.stageType.toUpperCase()}. Klik '+ Transaksi Baru' dulu untuk mencatat pembelian baru.`,
                'info'
            );
            return;
        }

        // Jika memilih WON / LOST dari dropdown chat, buka modal closing agar nominal/alasan tercatat
        if (targetStage.stageType === 'won' || targetStage.stageType === 'lost') {
            setIsClosingModalOpen(true);
            return;
        }

        setIsUpdatingStage(true);
        try {
            const res = await axios.post(`/crm/chat/${activeConv.id}/stage`, {
                stage_id: stageId,
            });
            if (res.data?.success && res.data.lead) {
                const updatedLead = res.data.lead;
                setActiveConv((prev) => ({
                    ...prev,
                    leadId: updatedLead.id,
                    stageId: updatedLead.stageId,
                    stageName: updatedLead.stageName,
                    stageColor: updatedLead.stageColor,
                    stageType: updatedLead.stageType,
                }));
                setConvList((prev) =>
                    prev.map((c) =>
                        c.id === activeConv.id
                            ? {
                                  ...c,
                                  leadId: updatedLead.id,
                                  stageId: updatedLead.stageId,
                                  stageName: updatedLead.stageName,
                                  stageColor: updatedLead.stageColor,
                                  stageType: updatedLead.stageType,
                              }
                            : c
                    )
                );
                showChatToast(`🏷️ Kualifikasi diubah ke "${updatedLead.stageName}"`);
            }
        } catch (e) {
            console.error('Gagal mengubah tahap kualifikasi:', e);
            alert('Gagal mengubah tahap kualifikasi: ' + (e.response?.data?.message || e.message));
        } finally {
            setIsUpdatingStage(false);
        }
    };

    // Buka peluang / transaksi baru secara eksplisit di room yang sama (Multi-Closing)
    const handleCreateNewDeal = async () => {
        if (!activeConv?.id) return;
        setIsUpdatingStage(true);
        try {
            const res = await axios.post(`/crm/chat/${activeConv.id}/new-lead`);
            if (res.data?.success && res.data.lead) {
                const newLead = res.data.lead;
                setActiveConv((prev) => ({
                    ...prev,
                    status: 'open',
                    leadId: newLead.id,
                    stageId: newLead.stageId,
                    stageName: newLead.stageName,
                    stageColor: newLead.stageColor,
                    stageType: newLead.stageType,
                    assignedToId: newLead.assignedToId,
                    assignedToName: newLead.assignedToName,
                    isAssignedToMe: newLead.isAssignedToMe,
                }));
                setConvList((prev) =>
                    prev.map((c) =>
                        c.id === activeConv.id
                            ? {
                                  ...c,
                                  status: 'open',
                                  leadId: newLead.id,
                                  stageId: newLead.stageId,
                                  stageName: newLead.stageName,
                                  stageColor: newLead.stageColor,
                                  stageType: newLead.stageType,
                              }
                            : c
                    )
                );
                showChatToast('✨ Transaksi baru dibuka! Silakan lanjutkan kualifikasi atau klik Closing Deal.');
            }
        } catch (e) {
            alert('Gagal membuka transaksi baru: ' + (e.response?.data?.message || e.message));
        } finally {
            setIsUpdatingStage(false);
        }
    };

    // Closing modal success callback
    const handleClosingSuccess = (newStatus, newAmount, responseData = null) => {
        const matchedStage =
            newStatus === 'deal'
                ? pipelineStages.find((s) => s.stageType === 'won')
                : newStatus === 'lost'
                ? pipelineStages.find((s) => s.stageType === 'lost')
                : pipelineStages.find((s) => s.slug === 'negotiation') ||
                  pipelineStages.find((s) => s.stageType === 'open');

        setActiveConv((prev) => ({
            ...prev,
            closingStatus: newStatus,
            closingAmount: newAmount,
            ...(responseData?.wonCount !== undefined
                ? {
                      wonCount: responseData.wonCount,
                      totalWonAmount: responseData.totalWonAmount,
                      formattedTotalWonAmount: responseData.formattedTotalWonAmount,
                      dealHistory: responseData.dealHistory || prev.dealHistory,
                  }
                : {}),
            ...(responseData?.businessUnitId !== undefined
                ? {
                      businessUnitId: responseData.businessUnitId,
                      businessUnitName: responseData.businessUnitName || 'Umum',
                  }
                : {}),
            ...(responseData?.leadTemperature !== undefined
                ? { leadTemperature: responseData.leadTemperature }
                : {}),
            ...(responseData?.leadInterestType !== undefined
                ? { leadInterestType: responseData.leadInterestType }
                : {}),
            ...(responseData?.nextFollowUpLabel !== undefined
                ? {
                      nextFollowUpLabel: responseData.nextFollowUpLabel,
                      nextFollowUpAt: responseData.nextFollowUpAt || '',
                  }
                : {}),
            ...(responseData?.closingNotes !== undefined
                ? { closingNotes: responseData.closingNotes }
                : {}),
            ...(matchedStage
                ? {
                      stageId: matchedStage.id,
                      stageName: matchedStage.name,
                      stageColor: matchedStage.color,
                      stageType: matchedStage.stageType,
                  }
                : {}),
        }));

        setConvList((prev) =>
            prev.map((c) =>
                c.id === activeConv?.id
                    ? {
                          ...c,
                          closingStatus: newStatus,
                          closingAmount: newAmount,
                          ...(responseData?.businessUnitId !== undefined
                ? {
                      businessUnitId: responseData.businessUnitId,
                      businessUnitName: responseData.businessUnitName || 'Umum',
                  }
                : {}),
            ...(responseData?.leadTemperature !== undefined
                ? { leadTemperature: responseData.leadTemperature }
                : {}),
            ...(responseData?.leadInterestType !== undefined
                ? { leadInterestType: responseData.leadInterestType }
                : {}),
            ...(responseData?.nextFollowUpLabel !== undefined
                ? {
                      nextFollowUpLabel: responseData.nextFollowUpLabel,
                      nextFollowUpAt: responseData.nextFollowUpAt || '',
                  }
                : {}),
            ...(responseData?.closingNotes !== undefined
                ? { closingNotes: responseData.closingNotes }
                : {}),
            ...(matchedStage
                              ? {
                                    stageId: matchedStage.id,
                                    stageName: matchedStage.name,
                                    stageColor: matchedStage.color,
                                    stageType: matchedStage.stageType,
                                }
                              : {}),
                      }
                    : c
            )
        );

        showChatToast(
            responseData?.message ||
                (newStatus === 'deal'
                    ? `🎉 Closing berhasil dicatat (Rp ${Number(newAmount || 0).toLocaleString('id-ID')})!`
                    : 'Status closing berhasil diperbarui.')
        );
    };

    // Callback saat pesan baru berhasil terkirim via ChatStream
    const handleNewMessageSent = (sentMsg) => {
        const msgText = sentMsg.text || sentMsg.message || '';
        const msgTime = sentMsg.time || sentMsg.created_at || '';

        // Tambahkan ke messages dengan proteksi deduplikasi (cegah double bubble)
        setActiveMessages((prev) => {
            const exists = prev.some(
                (m) =>
                    (sentMsg.id && m.id && parseInt(m.id) === parseInt(sentMsg.id)) ||
                    (msgText !== '' && msgTime && m.time === msgTime && (m.text === msgText || m.message === msgText))
            );
            if (exists) return prev;

            return [
                ...prev,
                {
                    ...sentMsg,
                    id: sentMsg.id,
                    text: msgText,
                    message: msgText,
                    time: msgTime,
                    created_at: msgTime,
                    isCs: true,
                },
            ];
        });

        // Update preview di sidebar list & reset SLA awaiting timer karena CS sudah membalas
        const previewText =
            msgText ||
            (sentMsg.product?.name ? `Produk: ${sentMsg.product.name}` : '') ||
            (sentMsg.attachments?.length > 0 ? 'Mengirim lampiran' : '');

        setConvList((prev) => {
            const targetIndex = prev.findIndex((c) => c.id === activeConv?.id);
            if (targetIndex !== -1) {
                const target = { ...prev[targetIndex] };
                target.lastMessage = previewText;
                target.lastMessageTime = msgTime;
                target.lastTime = msgTime;
                target.awaitingReply = false;
                target.waitingSinceIso = null;
                target.waitingMinutes = 0;
                const filtered = prev.filter((c) => c.id !== activeConv?.id);
                return [target, ...filtered];
            }
            return prev;
        });

        // Clear product attachment
        setSelectedProduct(null);

        if (sentMsg.product && activeConv?.id) {
            setActiveConv((prev) =>
                prev
                    ? {
                          ...prev,
                          product: {
                              id: sentMsg.product.id,
                              unit_id: sentMsg.product.unit_id || null,
                              unit_code: sentMsg.product.unit_code || null,
                              imei: sentMsg.product.imei || null,
                              masked_imei: sentMsg.product.masked_imei || null,
                              name: sentMsg.product.name,
                              itemNo: sentMsg.product.item_no || prev.product?.itemNo || null,
                              brand: sentMsg.product.brand || '',
                              price: sentMsg.product.formatted_price || sentMsg.product.price_label || '',
                              numericPrice: sentMsg.product.price,
                              warehouseName: sentMsg.product.warehouse_name || null,
                              batteryHealth: sentMsg.product.battery_health || null,
                          },
                      }
                    : prev
            );
        }
    };

    // Kirim form permintaan No. WA & Data Order ke chat pelanggan
    const handleSendContactRequest = async () => {
        if (!activeConv?.id || isSendingContactRequest) return;
        setIsSendingContactRequest(true);
        try {
            const res = await axios.post(`/crm/chat/${activeConv.id}/request-contact`, {
                ask_fulfillment: true,
            });
            if (res.data?.success && res.data.message) {
                handleNewMessageSent(res.data.message);
                showChatToast('📋 Form permintaan No. WA terkirim ke pelanggan.');
            }
        } catch (err) {
            showChatToast(err.response?.data?.message || 'Gagal mengirim form permintaan kontak.', 'info');
        } finally {
            setIsSendingContactRequest(false);
        }
    };

    return (
        <EcommerceLayout title="Live Chat CS & CRM Suite">
            <Head title="Live Chat CS & CRM" />

            {chatToast && (
                <div
                    className={`fixed bottom-16 sm:bottom-5 left-3 right-3 sm:left-auto sm:right-5 z-50 px-4 py-3 rounded-2xl shadow-xl text-xs font-bold text-white flex items-center gap-2 animate-in fade-in slide-in-from-bottom-2 ${
                        chatToast.tone === 'info' ? 'bg-indigo-700' : 'bg-slate-900'
                    }`}
                >
                    <span>{chatToast.message}</span>
                </div>
            )}

            <div className="flex h-full w-full overflow-hidden relative bg-white">
                {/* 1. Sidebar Antrean Chat (Kiri — Full width di HP saat mode 'list', docked di >= md) */}
                <div
                    className={`${
                        mobileView === 'chat' ? 'hidden md:flex' : 'flex'
                    } w-full md:w-72 lg:w-76 xl:w-80 shrink-0 h-full md:border-r border-slate-200/80 bg-white flex-col overflow-hidden`}
                >
                    <ChatSidebar
                        conversations={convList}
                        activeId={activeConv?.id}
                        businessUnits={businessUnits}
                        pipelineStages={pipelineStages}
                        queueCounts={queueCounts}
                        filters={filters}
                        onSelectChat={handleSelectChat}
                        canClearChat={canClearChat}
                        onOpenBulkClear={() => setClearModalMode('bulk_clear')}
                    />
                </div>

                {/* 2. Workspace Percakapan (Tengah — Full width di HP saat mode 'chat', selalu tampil di >= md) */}
                <div
                    className={`${
                        mobileView === 'list' ? 'hidden md:flex' : 'flex'
                    } flex-1 h-full min-w-0 bg-slate-50 flex-col relative overflow-hidden`}
                >
                    <ChatStream
                        activeConv={activeConv}
                        customerCrm={activeCrm}
                        messages={activeMessages}
                        onMobileBack={() => setMobileView('list')}
                        quickReplies={quickReplyList}
                        canManageQuickReplies={canManageQuickReplies}
                        canClearChat={canClearChat}
                        canUseAi={canUseAi}
                        onOpenQuickReplyManager={() => setIsQuickReplyManagerOpen(true)}
                        onOpenClearMessages={() => setClearModalMode('clear_messages')}
                        onOpenDeleteConversation={() => setClearModalMode('delete_conversation')}
                        isCrmPanelOpen={isDesktopPanelOpen}
                        onToggleCrmPanel={handleToggleCrmPanel}
                        currentUserName={auth?.user?.name || 'CS'}
                        onOpenClosingModal={() => setIsClosingModalOpen(true)}
                        onOpenVoucherModal={() => setIsVoucherModalOpen(true)}
                        onOpenProductPicker={() => setIsProductPickerOpen(true)}
                        onOpenBuybackModal={() => setIsBuybackModalOpen(true)}
                        onOpenWaHandoffModal={() => setIsWaHandoffModalOpen(true)}
                        onFollowUpWa={handleFollowUpWa}
                        onSendContactRequest={handleSendContactRequest}
                        isSendingContactRequest={isSendingContactRequest}
                        onClaimToggle={handleClaimToggle}
                        onOpenHandoverModal={() => setIsHandoverModalOpen(true)}
                        aiCsConfig={aiCsConfig}
                        chatMediaConfig={chatMediaConfig}
                        onToggleAiPause={handleToggleAiPause}
                        pipelineStages={pipelineStages}
                        onQuickStageChange={handleQuickStageChange}
                        onCreateNewDeal={handleCreateNewDeal}
                        isUpdatingStage={isUpdatingStage}
                        selectedProduct={selectedProduct}
                        onRemoveProduct={() => setSelectedProduct(null)}
                        onNewMessageSent={handleNewMessageSent}
                    />
                </div>

                {/* 3A. Panel Info CRM Kanan Docked (Desktop >= 1280px, Collapsible) */}
                {isDesktopPanelOpen && activeConv && (
                    <aside className="hidden xl:flex w-80 shrink-0 h-full border-l border-slate-200/80 bg-white flex-col overflow-hidden">
                        <Customer360Drawer
                            mode="panel"
                            isOpen={true}
                            onClose={() => setIsDesktopPanelOpen(false)}
                            customerCrm={activeCrm}
                            activeConv={activeConv}
                            onClaimToggle={handleClaimToggle}
                            onOpenHandoverModal={() => setIsHandoverModalOpen(true)}
                            onOpenClosingModal={() => setIsClosingModalOpen(true)}
                            onCreateNewDeal={handleCreateNewDeal}
                            onSendContactRequest={handleSendContactRequest}
                            onFollowUpWa={handleFollowUpWa}
                            onLinkMekariRoom={handleLinkMekariRoom}
                            onToast={showChatToast}
                            isSendingContactRequest={isSendingContactRequest}
                            onNotesSaved={(savedNotes, savedBuId, savedBuName) => {
                                setActiveConv((prev) =>
                                    prev
                                        ? {
                                              ...prev,
                                              closingNotes: savedNotes,
                                              ...(savedBuId !== undefined
                                                  ? {
                                                        businessUnitId: savedBuId,
                                                        businessUnitName: savedBuName || 'Umum',
                                                    }
                                                  : {}),
                                          }
                                        : prev
                                );
                                if (savedBuId !== undefined && activeConv?.id) {
                                    setConvList((prev) =>
                                        prev.map((c) =>
                                            c.id === activeConv.id
                                                ? {
                                                      ...c,
                                                      businessUnitId: savedBuId,
                                                      businessUnitName: savedBuName || null,
                                                  }
                                                : c
                                        )
                                    );
                                }
                            }}
                        />
                    </aside>
                )}

                {/* 3B. Panel Info CRM Slide-Over Drawer (Layar < 1280px) */}
                <Customer360Drawer
                    mode="drawer"
                    isOpen={isMobileDrawerOpen}
                    onClose={() => setIsMobileDrawerOpen(false)}
                    customerCrm={activeCrm}
                    activeConv={activeConv}
                    onClaimToggle={handleClaimToggle}
                    onOpenHandoverModal={() => {
                        setIsMobileDrawerOpen(false);
                        setIsHandoverModalOpen(true);
                    }}
                    onOpenClosingModal={() => {
                        setIsMobileDrawerOpen(false);
                        setIsClosingModalOpen(true);
                    }}
                    onCreateNewDeal={handleCreateNewDeal}
                    onSendContactRequest={handleSendContactRequest}
                    onFollowUpWa={handleFollowUpWa}
                    onLinkMekariRoom={handleLinkMekariRoom}
                    onToast={showChatToast}
                    isSendingContactRequest={isSendingContactRequest}
                    onNotesSaved={(savedNotes, savedBuId, savedBuName) => {
                        setActiveConv((prev) =>
                            prev
                                ? {
                                      ...prev,
                                      closingNotes: savedNotes,
                                      ...(savedBuId !== undefined
                                          ? {
                                                businessUnitId: savedBuId,
                                                businessUnitName: savedBuName || 'Umum',
                                            }
                                          : {}),
                                  }
                                : prev
                        );
                        if (savedBuId !== undefined && activeConv?.id) {
                            setConvList((prev) =>
                                prev.map((c) =>
                                    c.id === activeConv.id
                                        ? {
                                              ...c,
                                              businessUnitId: savedBuId,
                                              businessUnitName: savedBuName || null,
                                          }
                                        : c
                                )
                            );
                        }
                    }}
                />

                {/* 3.5 Modal Kelola Template Balas Cepat Dinamis (Admin / Supervisor) */}
                <QuickReplyManagerModal
                    isOpen={isQuickReplyManagerOpen}
                    onClose={() => setIsQuickReplyManagerOpen(false)}
                    businessUnits={businessUnits || []}
                    categories={quickReplyCategories || []}
                    currentUserName={auth?.user?.name || 'CS'}
                    onChanged={(activeTemplates) => {
                        setQuickReplyList(activeTemplates);
                    }}
                />

                {/* 4. Quick Voucher Modal */}
                <QuickVoucherModal
                    isOpen={isVoucherModalOpen}
                    onClose={() => setIsVoucherModalOpen(false)}
                    activeCoupons={activeCoupons}
                    canCreateQuickVoucher={canCreateQuickVoucher}
                    onSendCouponText={(text) => {
                        // Kirim kupon via chat stream
                        axios
                            .post(`/crm/chat/${activeConv?.id}/send`, {
                                message: text,
                            })
                            .then((res) => {
                                if (res.data?.success && res.data.message) {
                                    handleNewMessageSent(res.data.message);
                                }
                            })
                            .catch((err) => {
                                console.error('Gagal mengirim kupon:', err);
                            });
                    }}
                />

                {/* 5. Closing Status Modal */}
                <ClosingModal
                    isOpen={isClosingModalOpen}
                    onClose={() => setIsClosingModalOpen(false)}
                    activeConv={activeConv}
                    customerCrm={activeCrm}
                    selectedProduct={selectedProduct}
                    lostReasons={lostReasons}
                    onClosingSuccess={handleClosingSuccess}
                />

                {/* 6. Product Catalog Picker Modal */}
                <ProductPickerModal
                    isOpen={isProductPickerOpen}
                    onClose={() => setIsProductPickerOpen(false)}
                    activeBusinessUnitId={activeConv?.businessUnitId || null}
                    activeBusinessUnitName={activeConv?.businessUnitName || null}
                    activeCustomerName={activeConv?.userName || null}
                    recentCustomerMessages={(activeMessages || [])
                        .filter((m) => !m.isCs && String(m.text || m.message || '').trim() !== '')
                        .slice(-2)
                        .map((m) => ({
                            id: m.id,
                            text: String(m.text || m.message || '').trim(),
                            time: m.time || m.created_at || '',
                        }))}
                    onSelectProduct={(product) => {
                        setSelectedProduct(product);
                        setIsProductPickerOpen(false);
                    }}
                />

                {/* 7. Buyback & Trade-In Simulator Modal */}
                <BuybackSimulatorModal
                    isOpen={isBuybackModalOpen}
                    onClose={() => setIsBuybackModalOpen(false)}
                    onSendEstimateText={(text) => {
                        if (!activeConv?.id) return;
                        axios
                            .post(`/crm/chat/${activeConv.id}/send`, {
                                message: text,
                            })
                            .then((res) => {
                                if (res.data?.success && res.data.message) {
                                    handleNewMessageSent(res.data.message);
                                }
                            })
                            .catch((err) => {
                                console.error('Gagal mengirim estimasi buyback:', err);
                            });
                    }}
                />

                {/* 8. WhatsApp Closing Handoff Modal */}
                <WaClosingHandoffModal
                    isOpen={isWaHandoffModalOpen}
                    onClose={() => setIsWaHandoffModalOpen(false)}
                    activeConv={activeConv}
                    selectedProduct={selectedProduct}
                    activeCoupons={activeCoupons}
                    onHandoffSent={(msg) => {
                        handleNewMessageSent(msg);
                        showChatToast('📲 Kartu Closing WhatsApp terkirim ke pelanggan.');
                    }}
                />

                {/* 8.5 Hybrid Mekari Qontak Follow-Up Modal */}
                <MekariFollowUpModal
                    isOpen={Boolean(mekariFollowUpTarget)}
                    onClose={() => setMekariFollowUpTarget(null)}
                    waFollowUp={mekariFollowUpTarget}
                    endpointUrl={activeConv?.id ? `/crm/chat/${activeConv.id}/mekari-followup` : null}
                    onToast={(msg, tone = 'success') => showChatToast(msg, tone)}
                    onSent={(data) => {
                        if (data?.room_id) {
                            setActiveConv((prev) =>
                                prev
                                    ? {
                                          ...prev,
                                          waFollowUp: prev.waFollowUp
                                              ? {
                                                    ...prev.waFollowUp,
                                                    qontakRoomId: data.room_id,
                                                    mekariInboxUrl: data.open_url || prev.waFollowUp.mekariInboxUrl,
                                                }
                                              : prev.waFollowUp,
                                      }
                                    : prev
                            );
                        }
                    }}
                />

                {/* 9. Modal Bersihkan / Hapus Chat (Permission: clear-cs-chat) */}
                <ClearChatModal
                    mode={clearModalMode}
                    activeConv={activeConv}
                    onClose={() => setClearModalMode(null)}
                    onSuccess={(mode, data) => {
                        if (mode === 'clear_messages') {
                            setActiveMessages([]);
                            showChatToast(data?.message || 'Isi pesan percakapan berhasil dibersihkan.');
                        } else if (mode === 'delete_conversation') {
                            const deletedId = activeConv?.id;
                            setConvList((prev) => prev.filter((c) => c.id !== deletedId));
                            setActiveConv(null);
                            setActiveMessages([]);
                            setMobileView('list');
                            showChatToast(data?.message || 'Percakapan berhasil dihapus.');
                            router.get('/crm/chat', { ...filters, active: '' }, { preserveScroll: true });
                        } else if (mode === 'bulk_clear') {
                            setMobileView('list');
                            showChatToast(data?.message || 'Pembersihan chat massal selesai.');
                            router.get('/crm/chat', { ...filters, active: '' }, { preserveScroll: true });
                        }
                    }}
                />
                {/* 10. Modal Oper Handle / Handover Shift CS */}
                <HandoverShiftModal
                    isOpen={isHandoverModalOpen}
                    onClose={() => setIsHandoverModalOpen(false)}
                    activeConv={activeConv}
                    csAgents={csAgents}
                    onTransferSuccess={handleTransferSuccess}
                />
            </div>
        </EcommerceLayout>
    );
}
