import os
from collections import OrderedDict
from threading import Lock

import onnxruntime as ort
from rembg.sessions import BiRefNetSessionGeneral, BiRefNetSessionGeneralLite, U2netpSession, U2netSession

FAST_MODEL = "u2netp"
PRODUCT_MODEL = "u2net-product"
MODELS = {
    FAST_MODEL: "Fastest CPU model for everyday photos and batches",
    PRODUCT_MODEL: "Full U²-Net with background spill cleanup for opaque products",
    "u2net": "Full U²-Net general-purpose background removal",
    "birefnet-general-lite": "Balanced quality and CPU resource usage",
    "birefnet-general": "High-quality general-purpose background removal",
}


class CPUSession:
    def __init__(self, providers):
        self.model_name = self.name()
        options = ort.SessionOptions()
        options.intra_op_num_threads = int(os.getenv("OMP_NUM_THREADS", "2"))
        options.inter_op_num_threads = 1
        # Reuse allocations for the compact model. Keep memory bounded for larger models.
        options.enable_cpu_mem_arena = self.model_name == FAST_MODEL
        options.enable_mem_pattern = self.model_name == FAST_MODEL
        self.inner_session = ort.InferenceSession(
            self.download_models(), sess_options=options, providers=providers
        )


class CPUU2net(CPUSession, U2netSession):
    pass


class CPUU2netp(CPUSession, U2netpSession):
    pass


class CPUBiRefNetLite(CPUSession, BiRefNetSessionGeneralLite):
    pass


class CPUBiRefNet(CPUSession, BiRefNetSessionGeneral):
    pass


SESSION_CLASSES = {
    session_class.name(): session_class
    for session_class in (CPUU2netp, CPUU2net, CPUBiRefNetLite, CPUBiRefNet)
}


def new_cpu_session(name, *, providers):
    return SESSION_CLASSES[name](providers)


class ModelUnavailable(Exception):
    pass


class ModelManager:
    def __init__(self, cache_size=1, session_factory=new_cpu_session):
        self.cache_size = cache_size
        self.session_factory = session_factory
        self.sessions = OrderedDict()
        self.lock = Lock()

    def is_loaded(self, name):
        # A cold load holds the cache lock. Health checks should never wait on it.
        if not self.lock.acquire(blocking=False):
            return False
        try:
            return self.session_name(name) in self.sessions
        finally:
            self.lock.release()

    @staticmethod
    def session_name(name):
        return "u2net" if name == PRODUCT_MODEL else name

    def get(self, name):
        if name not in MODELS:
            raise ValueError("Unsupported model")

        name = self.session_name(name)
        with self.lock:
            if name not in self.sessions:
                if len(self.sessions) >= self.cache_size:
                    self.sessions.popitem(last=False)
                try:
                    self.sessions[name] = self.session_factory(
                        name, providers=["CPUExecutionProvider"]
                    )
                except Exception as exc:
                    raise ModelUnavailable(name) from exc
            self.sessions.move_to_end(name)
            return self.sessions[name]
